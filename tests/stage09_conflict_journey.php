<?php
/** 0.2.4: real conflict form in the entrant-list header, with live timing/access. */
require __DIR__.'/support/stage09.php';
$judge=as09NewJudge('Conflict timing'); $event=ascEvent();
$invitation=$scores->GetInvitationService()->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16)));
$service=$scores->GetInvitationService();
$setWindow=static function(bool $future) use($db,$event) {
    $db->Execute('UPDATE '.cms_db_prefix().AwardsEvents::EVENTS_TABLE.' SET applications_close_at=?,judging_deadline_at=? WHERE event_id=?',
        [$future?'2099-01-01 00:00:00':'2026-06-01 17:00:00',$future?'2099-02-01 00:00:00':'2026-06-29 17:00:00',$event]);
};
$label='If you know an entrant within this category or have another perceived conflict of interest, please report it here.';
$button='Declare conflict of interest'; $id=$invitation['assignment_id'];
as09Login($judge); $setWindow(true); $_SERVER['REQUEST_METHOD']='GET';
[$status,$html]=as09Action('portal');
ascCheck($status===200 && strpos($html,'Accept category')!==false && strpos($html,'Decline category')!==false,'Early pending invitation retains normal responses');
ascCheck(strpos($html,$button)===false && strpos($html,$label)===false && strpos($html,'action="conflict"')===false,'No early pending conflict information/form');
ascCheck(as09Action('category',['event_id'=>$event,'category_id'=>4])[0]===403,'Pending judge cannot enter category to obtain a conflict form');
as09Refuse(fn()=>$service->declareConflict($id,'Pending before close',bin2hex(random_bytes(16))),'denied');
$setWindow(false); [$status,$html]=as09Action('portal');
ascCheck($status===200 && strpos($html,'Accept category')!==false && strpos($html,$button)===false,'Pending invitation has no conflict form after close either');
as09Refuse(fn()=>$service->declareConflict($id,'Pending after close',bin2hex(random_bytes(16))),'denied');
$setWindow(true); $service->acceptInvitation($id,bin2hex(random_bytes(16)));
[$status,$html]=as09Action('portal');
ascCheck($status===200 && strpos($html,'Status: accepted')!==false && strpos($html,$scores->Lang('category_waiting'))!==false,'Early acceptance remains available with category waiting guidance');
ascCheck(strpos($html,$button)===false && strpos($html,$label)===false && strpos($html,'action="conflict"')===false,'Accepted before close has no conflict form');
ascCheck(as09Action('category',['event_id'=>$event,'category_id'=>4])[0]===403,'Accepted before-close category URL cannot expose control or entrants');
$before=$db->GetRow('SELECT * FROM '.AwardsScoresContract::table('assignments').' WHERE assignment_id=?',[$id]);
$operations=$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('operations'));
$outbox=$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('outbox'));
as09Refuse(fn()=>$service->declareConflict($id,'Accepted before close',bin2hex(random_bytes(16))),'denied');
ascCheck($db->GetRow('SELECT * FROM '.AwardsScoresContract::table('assignments').' WHERE assignment_id=?',[$id])===$before &&
    $db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('operations'))===$operations &&
    $db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('outbox'))===$outbox,'Early refusal changes no assignment/operation/notification');
$setWindow(false); [$status,$html]=as09Action('portal');
ascCheck($status===200 && strpos($html,$label)===false && strpos($html,$button)===false && strpos($html,'action="conflict"')===false,'Accepted post-close invitation card has no conflict control');
ascCheck(strpos($html,'View category entries')!==false,'Invitation card links to the entrant list');
[$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4]);
ascCheck($status===200 && strpos($html,$label)!==false && strpos($html,$button)!==false,'Assigned category header renders exact conflict wording');
$dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom);
ascCheck($xp->query('//header[contains(@class,"pageHeader")]/div[contains(@class,"headerActions")]/details/summary')->length===1,'Control belongs to the Entries category header action area');
ascCheck($xp->query('//details[@open]')->length===0 && $xp->query('//details//textarea[@required]')->length===1,'Reason form is initially collapsed, keyboard-operable and required');
ascCheck(strpos($html,$scores->Lang('conflict_effect'))!==false &&
    str_contains($html,'The Head Judge for this event keeps read-only access.'),'Conflict notice explains both assignment revocation and retained Head access');
ascCheck(strpos($html,'Reason for the whole-category conflict')===false && strpos($html,'Declare category conflict')===false,'Old confusing captions removed');
ascCheck(strpos($html,$scores->Lang('no_entries'))!==false,'Empty authorised categories retain the same date/assignment boundary');
$extract=static function(string $html): array {
    $dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom); $forms=$xp->query('//form[@action="conflict"]');
    if ($forms->length!==1) { throw new RuntimeException('Expected one real conflict form'); }
    $post=[]; foreach ($xp->query('.//input[@type="hidden"]',$forms->item(0)) as $input) { $post[$input->getAttribute('name')]=$input->getAttribute('value'); }
    $post['m1_reason']='Perceived conflict with an entrant'; return $post;
};
$params=static function(array $post): array { $values=[]; foreach ($post as $key=>$value) { if (strpos($key,'m1_')===0) { $values[substr($key,3)]=$value; } } return $values; };
$issued=$extract($html); $_SERVER['REQUEST_METHOD']='POST'; $_POST=[];
ascCheck(as09Action('conflict',$params($issued))[0]===403,'Header action requires actual POST CSRF inputs');
$forged=$issued; $forged['m1_assignment_id']=$id+1; $_POST=$forged;
ascCheck(as09Action('conflict',$params($forged))[0]===403,'Issued category form cannot target another assignment');
$_SERVER['REQUEST_METHOD']='GET'; [$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4]);
$stale=$extract($html); $setWindow(true); $_SERVER['REQUEST_METHOD']='POST'; $_POST=$stale;
ascCheck(as09Action('conflict',$params($_POST))[0]===403,'Captured real POST form refuses if closing date moves into future');
ascCheck($db->GetRow('SELECT * FROM '.AwardsScoresContract::table('assignments').' WHERE assignment_id=?',[$id])===$before,'Refused stale form leaves accepted assignment intact');
as09Manager(); $stock=$scores->GetTemplateService()->load('','portal')->get_content(); $settings=$scores->GetSettingsService()->getSettings();
$lifecycle->run('upgrade');
ascCheck($scores->GetTemplateService()->load('','portal')->get_content()===$stock && $scores->GetSettingsService()->getSettings()===$settings,'Upgrade leaves saved stock content/settings intact; language keys provide new copy');
$setWindow(false); as09Login($judge); $_SERVER['REQUEST_METHOD']='GET'; [$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4]);
$_POST=$extract($html); $_SERVER['REQUEST_METHOD']='POST'; [$status,$result]=as09Action('conflict',$params($_POST));
ascCheck($status===200 && strpos($result,'Status: conflicted')!==false && strpos($result,'action="conflict"')===false,'Real post-close form submission declares conflict once');
as09Refuse(fn()=>$entriesModule->GetJudgingService()->listCategoryEntries($event,4),'denied');
ascCheck(as09Action('category',['event_id'=>$event,'category_id'=>4])[0]===403,'Saved category URL revoked after actual header form submission');
ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('outbox')." WHERE message_kind='initial_conflict'")===1,'One queued organiser alert, without sending mail');
echo 'Stage 09 conflict timing/wording amendment: '.$GLOBALS['aej_checks']." checks passed.\n";
