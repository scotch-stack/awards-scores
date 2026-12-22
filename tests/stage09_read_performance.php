<?php
/** Real services/driver, disposable storage: populated reads and live refusals. */
require __DIR__.'/support/stage09.php';
$judge=as09NewJudge('Read performance'); $event=ascEvent();
$invitation=$scores->GetInvitationService()->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16)));
$db->Execute('INSERT INTO '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE.' VALUES (44,?,?)',['Entrant','active']);
$db->Execute('INSERT INTO '.cms_db_prefix().AwardsContacts::BUSINESS_PROFILES_TABLE.' (contact_id,business_name) VALUES (44,?)',['Live business']);
as09Login($judge); $scores->GetInvitationService()->acceptInvitation($invitation['assignment_id'],bin2hex(random_bytes(16)));
$ids=[]; $measurements=[]; $count=0; $metadata=[];
$observer=static function($sql) use(&$count,&$metadata) {
    ++$count;
    if (stripos($sql,'information_schema.')===false) { return; }
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
        $class=$frame['class'] ?? '';
        if (($frame['function'] ?? '')!=='duringReadyOperation' && in_array($class,['AwardsScoresSchema','AwardsEventsJudgingSchema','AwardsEntriesJudgingSchema','AwardsJudgesSchema'],true)) {
            $metadata[$class]=($metadata[$class] ?? 0)+1; break;
        }
    }
};
foreach ([1,8,40] as $size) {
    while (count($ids)<$size) { $ids[]=as09Entry($event); }
    $count=0; $metadata=[]; $db->SetDebugMode(true,$observer); $started=microtime(true);
    [$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4]);
    $elapsed=microtime(true)-$started; $db->SetDebugMode(false);
    $measurements[$size]=['seconds'=>round($elapsed,3),'queries'=>$count,'structural_metadata'=>$metadata];
    fwrite(STDERR,'Category '.$size.': '.json_encode($measurements[$size])."\n");
    ascCheck($status===200 && substr_count($html,'Live business')===$size,'Render exactly '.$size.' assigned entries');
    ascCheck(strpos($html,'Private answer')===false && strpos($html,'evidence_id')===false,'List does not assemble answers/evidence');
}
ascCheck($measurements[1]['structural_metadata']===$measurements[8]['structural_metadata'] &&
    $measurements[8]['structural_metadata']===$measurements[40]['structural_metadata'],'Structural validation is independent of category size');
ascCheck($measurements[8]['seconds']<5,'Eight-entry category meets five-second local target');
ascCheck($measurements[40]['queries']<5000,'Forty-entry read has a bounded query budget');

$read=$entriesModule->GetJudgingService(); $entry=$ids[0];
$generation=(int)$db->GetOne('SELECT generation FROM '.cms_db_prefix().AwardsEntries::JUDGING_COORDINATION_TABLE.' WHERE event_id=? AND category_id=4',[$event]);
$sessionId=$invitation['session_id'];
$changed=false;
$db->fault=function($sql) use(&$changed,$db,$event,$entry,$sessionId) {
    if (!$changed && strpos($sql,'c.display_name AS _display_name')!==false) {
        $changed=true;
        $db->Execute('UPDATE '.cms_db_prefix().AwardsEntries::JUDGING_COORDINATION_TABLE.' SET generation=generation+1 WHERE event_id=? AND category_id=4',[$event]);
        $db->Execute('UPDATE '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE.' SET judging_content_revision=judging_content_revision+1 WHERE entry_id=?',[$entry]);
        // Represent the coherent state after a committed C04 source revision,
        // not a broken one-owner generation update that fails for another reason.
        $db->Execute('UPDATE '.AwardsScoresContract::table('categories').' SET generation=generation+1 WHERE session_id=?',[$sessionId]);
        $db->Execute('UPDATE '.AwardsScoresContract::table('cards').' SET generation=generation+1 WHERE session_id=?',[$sessionId]);
    }
    return false;
};
try {
    $race=as09Refuse(fn()=>$scores->GetJudgingService()->duringReadyOperation(fn()=>$read->listCategoryEntries($event,4)),'stale_version');
    ascCheck($race instanceof AwardsEntriesJudgingConcurrencyException,'Coherent roster/revision race requests a reload rather than returning a partial list');
}
finally {
    $db->fault=null;
    $db->Execute('UPDATE '.cms_db_prefix().AwardsEntries::JUDGING_COORDINATION_TABLE.' SET generation=? WHERE event_id=? AND category_id=4',[$generation,$event]);
    $db->Execute('UPDATE '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE.' SET judging_content_revision=1 WHERE entry_id=?',[$entry]);
    $db->Execute('UPDATE '.AwardsScoresContract::table('categories').' SET generation=? WHERE session_id=?',[$generation,$sessionId]);
    $db->Execute('UPDATE '.AwardsScoresContract::table('cards').' SET generation=? WHERE session_id=?',[$generation,$sessionId]);
}
ascCheck($changed,'Revision/roster race was injected while assembling profiles');

// Patch dispatchers must not rewrite populated owner data or saved settings.
$snapshot=[];
foreach (['module_awardsevents_events','module_awardsentries_entries','module_awardsjudges_judges','module_awardsscores_assignments'] as $suffix) {
    $snapshot[$suffix]=$db->GetArray('SELECT * FROM '.cms_db_prefix().$suffix);
}
$writes=count($db->writes);
$eventUpgrade=function() { $oldversion='1.12.0'; $newversion='1.12.1'; include dirname(__DIR__,2).'/AwardsEvents/method.upgrade.php'; };
$entriesUpgrade=function() { $oldversion='0.24.0'; $newversion='0.24.1'; include dirname(__DIR__,2).'/AwardsEntries/method.upgrade.php'; };
$eventUpgrade->call($module); $entriesUpgrade->call($entriesModule);
ascCheck(count($db->writes)===$writes,'Events/Entries patch dispatchers do no DDL/data rewrite');
$settings=$scores->GetSettingsService()->getSettings();
$template=$scores->GetTemplateService()->load('','portal'); $template->set_content('Saved customised portal'); $template->save();
$lifecycle->run('upgrade'); $lifecycle->run('upgrade');
ascCheck($scores->GetTemplateService()->load('','portal')->get_content()==='Saved customised portal' && $scores->GetSettingsService()->getSettings()===$settings,'Scores repeated patch upgrade preserves settings and saved template');
$template->set_content(file_get_contents(dirname(__DIR__).'/templates/portal.tpl')); $template->save();
foreach ($snapshot as $suffix=>$before) { ascCheck($db->GetArray('SELECT * FROM '.cms_db_prefix().$suffix)===$before,'Patch upgrade preserves populated '.$suffix); }

$scores->GetJudgingService()->duringReadyOperation(function() use($read,$entry,$db,$contactsModule,$store,$judge,$event) {
    ascCheck($contactsModule->GetJudgingProfileService()->getForEntry($entry)['fields']['business_name']==='Live business','Initial live profile');
    $db->Execute('UPDATE '.cms_db_prefix().AwardsContacts::BUSINESS_PROFILES_TABLE.' SET business_name=? WHERE contact_id=44',['Updated business']);
    ascCheck($contactsModule->GetJudgingProfileService()->getForEntry($entry)['fields']['business_name']==='Updated business','Profile edit stays live inside the operation');
    $db->Execute('UPDATE '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE.' SET privacy_state=? WHERE contact_id=44',['anonymised']);
    ascCheck($contactsModule->GetJudgingProfileService()->getForEntry($entry)['available']===false,'Privacy change immediately suppresses profile');
    $db->Execute('UPDATE '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE.' SET privacy_state=? WHERE contact_id=44',['active']);
    $store->current=0;
    as09Refuse(fn()=>$read->authorizeEntryAccess($entry,'detail'),'denied');
    $store->current=$judge['mams_user_id'];
    $agreement=$db->GetRow('SELECT accepted_at FROM '.AwardsJudgesContract::table('agreements').' WHERE judge_id=?',[$judge['judge_id']]);
    $db->Execute('DELETE FROM '.AwardsJudgesContract::table('agreements').' WHERE judge_id=?',[$judge['judge_id']]);
    as09Refuse(fn()=>$read->authorizeEntryAccess($entry,'detail'));
    $db->Execute('INSERT INTO '.AwardsJudgesContract::table('agreements').' (judge_id,accepted_at) VALUES (?,?)',[$judge['judge_id'],$agreement['accepted_at']]);
    $db->Execute('UPDATE '.cms_db_prefix().AwardsEvents::EVENTS_TABLE.' SET applications_close_at=?,judging_deadline_at=? WHERE event_id=?',['2099-01-01 00:00:00','2099-02-01 00:00:00',$event]);
    as09Refuse(fn()=>$read->authorizeEntryAccess($entry,'detail'),'denied');
    $db->Execute('UPDATE '.cms_db_prefix().AwardsEvents::EVENTS_TABLE.' SET applications_close_at=?,judging_deadline_at=? WHERE event_id=?',['2026-06-01 17:00:00','2026-06-29 17:00:00',$event]);
    $db->Execute('UPDATE '.AwardsScoresContract::table('maintenance')." SET state='removing' WHERE control_id=1");
    as09Refuse(fn()=>$read->authorizeEntryAccess($entry,'detail'));
    $db->Execute('UPDATE '.AwardsScoresContract::table('maintenance')." SET state='active' WHERE control_id=1");
});

$owners=[
    'awardsevents'=> $module->GetJudgingService(),
    'awardsentries'=> $entriesModule->GetJudgingService(),
    'awardsjudges'=> $judges->GetJudgeService(),
    'awardsscores'=> $scores->GetJudgingService(),
];
foreach ($owners as $name=>$owner) {
    try { $owner->duringReadyOperation(static function() { throw new LogicException('Scope failure'); }); }
    catch (LogicException $e) { ascCheck($e->getMessage()==='Scope failure','Scope propagates callback failure: '.$name); }
    $db->fault=static function($sql,$params) use($name) { return stripos($sql,'information_schema.')!==false && strpos($sql.json_encode($params),'module_'.$name)!==false; };
    try {
        ascCheck($owner->getCapabilities()['ready']===false,'Explicit capabilities stay fresh: '.$name);
        as09Refuse(fn()=>$owner->duringReadyOperation(static function() { throw new LogicException('Stale scope reused'); }));
        if ($name==='awardsevents') {
            $failure=as09Refuse(fn()=>$read->listCategoryEntries($event,4),'unavailable');
            ascCheck($failure instanceof AwardsEntriesJudgingDependencyException,'Events admission failure retains the Entries facade error contract');
        }
    } finally { $db->fault=null; }
    ascCheck($owner->getCapabilities()['ready']===true,'Next independent operation recovers: '.$name);
    $owner->duringReadyOperation(function() use($owner,$db,$name) {
        $db->fault=static function($sql,$params) use($name) { return stripos($sql,'information_schema.')!==false && strpos($sql.json_encode($params),'module_'.$name)!==false; };
        try { ascCheck($owner->getCapabilities()['ready']===false,'Explicit diagnostics also fresh inside scope: '.$name); }
        finally { $db->fault=null; }
    });
}
$scores->GetInvitationService()->declareConflict($invitation['assignment_id'],'Runtime-style conflict',bin2hex(random_bytes(16)));
ascCheck(as09Action('category',['event_id'=>$event,'category_id'=>4])[0]===403,'Real conflict revokes the populated category URL');
echo 'Stage 09 populated reads/live state/readiness cleanup: '.$GLOBALS['aej_checks']." checks passed.\n";
