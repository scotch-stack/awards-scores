<?php
require __DIR__.'/support/native.php'; require __DIR__.'/support/design_manager.php';
$lifecycle->run('install');
ascCheck(CmsPermission::load(AwardsScores::MANAGE_PERMISSION)->name===AwardsScores::MANAGE_PERMISSION,'Native Manage Awards Scores permission');
ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.cms_db_prefix().'group_perms WHERE group_id=2')===1,'Only exact Admin receives permission');
ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.cms_db_prefix().'group_perms WHERE group_id=3')===0,'Other groups retain permissions');
ascCheck(count($lifecycle->handlers)===3,'Exactly three provider handlers');
$templates=$scores->GetTemplateService(); $default=$templates->load(); $default->set_content('Custom foundation notice'); $default->save();
$scores->GetSettingsService()->save(23,$scores->GetActorResolver()->resolveCentralAdmin());
$settings=$scores->GetSettingsService()->getSettings(); $groups=$store->groups;
$lifecycle->run('upgrade'); $lifecycle->run('upgrade');
ascCheck($templates->load()->get_content()==='Custom foundation notice','Repeated upgrade preserves customised default');
ascCheck($scores->GetSettingsService()->getSettings()===$settings,'Repeated upgrade preserves settings');
$foreignType=new CmsLayoutTemplateType(); $foreignType->set_originator('OtherModule'); $foreignType->set_name('foreign'); $foreignType->save();
$foreign=new CmsLayoutTemplate(); $foreign->set_name('Foreign notice'); $foreign->set_type($foreignType); $foreign->set_owner(7); $foreign->set_content('Retain foreign template'); $foreign->save();
ascRefuse(static function() use($templates) { $templates->load('Foreign notice'); },'invalid_request');
$judge=ajCreateJudge(); ajAccept($judge); $event=ascEvent();
$entry=(new AwardsEntriesEntryRepository())->createDraft(44,$event,3,4,'2026-01-01 00:00:00');
$evidence='fixture evidence bytes'; $evidencePath=$assets.'/shared-entry-evidence.docx'; file_put_contents($evidencePath,$evidence);
$anchor=(new AwardsEntriesAnswerRepository())->requireUploadAnchor($entry['entry_id'],$event,4,'core',0,100,'2026-12-11 10:00:00');
$evidenceRow=(new AwardsEntriesEvidenceRepository())->create(['entry_id'=>$entry['entry_id'],'answer_id'=>$anchor['answer_id'],'question_id'=>100,'evidence_position'=>1,
    'stored_name'=>'fixture.docx','original_name'=>'Evidence.docx','file_extension'=>'docx','mime_type'=>'application/octet-stream',
    'file_size_bytes'=>strlen($evidence),'sha256'=>hash('sha256',$evidence),'attached_at'=>'2026-12-11 10:00:00']);
$before=$db->GetRow('SELECT * FROM '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE.' WHERE entry_id=?',[$entry['entry_id']]);
// Shared identities, Entry, Event and owned Judges assets exist. Scores is empty.
$module->allowed=false;
ascRefuse(static function() use($lifecycle) { $lifecycle->run('uninstall'); },'dependency_unavailable'); $module->allowed=true;
ascCheck($service->getCapabilities()['ready'] && count($lifecycle->handlers)===3,'Unavailable/unauthorised reference report refuses before teardown');
$lifecycle->run('uninstall');
ascCheck($lifecycle->handlers===[] && $scores->preferences===[],'Empty uninstall removes only owned registrations/preferences');
ascCheck(CmsLayoutTemplate::load('Foreign notice')->get_content()==='Retain foreign template','Foreign template retained');
ascCheck($store->groups===$groups && isset($store->users[21]),'MAMS identity/groups retained');
ascCheck($judges->GetRepository()->find($judge)!==null,'Judge identity/acceptance retained');
ascCheck($db->GetRow('SELECT * FROM '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE.' WHERE entry_id=?',[$entry['entry_id']])===$before,'Entry retained');
ascCheck($module->GetJudgingService()->getEventContext($event)['event_id']===$event,'Event retained');
ascCheck(file_get_contents($evidencePath)===$evidence && (new AwardsEntriesEvidenceRepository())->findById($evidenceRow['evidence_id'])===$evidenceRow,'Shared evidence metadata and bytes retained');
foreach ([CmsLayoutTemplateType::class=>['_cache','_name_cache'],CmsLayoutTemplate::class=>['_obj_cache','_name_cache']] as $class=>$names) { foreach($names as$name) { (new ReflectionProperty($class,$name))->setValue(null,[]); } }
$collision=new CmsLayoutTemplate(); $collision->set_name('Awards Scores foundation notice'); $collision->set_type($foreignType); $collision->set_owner(7); $collision->set_content('Foreign collision'); $collision->save();
$lifecycle->run('install');
ascCheck($templates->load()->get_name()!=='Awards Scores foundation notice' && CmsLayoutTemplate::load('Awards Scores foundation notice')->get_content()==='Foreign collision','Reinstall uses unique owned factory name');
$session=ascSession($event,bin2hex(random_bytes(16))); $lifecycle->run('upgrade');
$handlers=$lifecycle->handlers;
ascRefuse(static function() use($lifecycle) { $lifecycle->run('uninstall'); },'participants_locked');
ascCheck($lifecycle->handlers===$handlers && $service->getCapabilities()['ready'],'Referenced refusal precedes handler/schema/template teardown');
$db->Execute('UPDATE '.AwardsScoresContract::table('maintenance')." SET state='removing'");
$writes=count($db->writes);
ascRefuse(static function() use($db) { AwardsScoresSchema::ensure($db); },'upgrade_required');
ascCheck(count($db->writes)===$writes,'Interrupted removal cannot be repaired into an unlocked reinstall');
echo 'Stage 08 lifecycle: '.$GLOBALS['aej_checks']." checks passed.\n";
