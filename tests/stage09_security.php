<?php
require __DIR__.'/support/stage09.php';
$head=as09NewJudge('Head'); $event=ascEvent(); $read=$entriesModule->GetJudgingService();
$module->GetJudgingService()->appointHeadJudge($event,$head['judge_id'],AwardsEventActor::admin(7)); as09Login($head);
$queue=$read->listCategoryEntries($event,4); ascCheck($queue['entries']===[],'Head authorises empty category before any invitation');
[$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4]);
ascCheck($status===200 && strpos($html,'Declare conflict of interest')===false,'Head inspection without own accepted assignment has no conflict control');
as09Manager(); [$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4]);
ascCheck($status===200 && strpos($html,'Declare conflict of interest')===false,'Central category inspection has no judge conflict control');
$GLOBALS['CMS_ADMIN_PAGE']=false; $store->current=17; $regionService->current=3;
ascCheck($scores->GetJudgingService()->duringReadyOperation(fn()=>$scores->GetPortalService()->categoryConflictAssignment($event,4))===null,'Owning Region receives no judge conflict action');
as09Login($head);

ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('categories'))===1 && (int)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('assignments'))===0,'First real Head inspection binds without invented assignment');
ascCheck(!$scores->GetParticipationProvider()->hasAcceptedParticipation($event,$head['judge_id'])['accepted'],'Head oversight alone never publishes');
as09Manager(); $module->GetJudgingService()->appointHeadJudge($event,null,AwardsEventActor::admin(7)); as09Login($head); as09Refuse(fn()=>$read->listCategoryEntries($event,4),'denied');
as09Manager(); $second=ascEvent(); $module->GetJudgingService()->appointHeadJudge($second,$head['judge_id'],AwardsEventActor::admin(7));
$a=$scores->GetInvitationService()->inviteJudge($second,4,$head['judge_id'],bin2hex(random_bytes(16)));
$scores->GetInvitationService()->withdrawInvitation($a['assignment_id'],'Initial withdrawal',bin2hex(random_bytes(16)));
as09Login($head); as09Refuse(fn()=>$read->listCategoryEntries($second,4),'denied');
as09Manager(); $third=ascEvent(); $module->GetJudgingService()->appointHeadJudge($third,$head['judge_id'],AwardsEventActor::admin(7));
$a=$scores->GetInvitationService()->inviteJudge($third,4,$head['judge_id'],bin2hex(random_bytes(16))); as09Login($head);
$scores->GetInvitationService()->acceptInvitation($a['assignment_id'],bin2hex(random_bytes(16)));
$store->users[$head['mams_user_id']]['groups'][]=2; as09Refuse(fn()=>$read->listCategoryEntries($third,4)); $store->users[$head['mams_user_id']]['groups']=[$store->groups['awardsJudges']];
$db->Execute('DELETE FROM '.AwardsJudgesContract::table('agreements').' WHERE judge_id=?',[$head['judge_id']]); as09Refuse(fn()=>$read->listCategoryEntries($third,4),'denied');
$judges->GetProfileService()->accept('1',$judges->GetActorResolver()->resolveJudge());
ascCheck($read->listCategoryEntries($third,4)['entries']===[],'Actual agreement restores current eligibility');
$scores->GetInvitationService()->declareConflict($a['assignment_id'],'Initial conflict',bin2hex(random_bytes(16)));
ascCheck($module->GetJudgingService()->getEventContext($third)['head_judge_id']===$head['judge_id'] &&
    $read->listCategoryEntries($third,4)['entries']===[],
    'The current Head retains read-only access to the empty category after declaring a conflict');
// Replaced-state denial is a boundary fixture; actual replacement remains Stage 12.
$db->Execute('UPDATE '.AwardsScoresContract::table('assignments')." SET state='replaced' WHERE assignment_id=?",[$a['assignment_id']]); as09Refuse(fn()=>$read->listCategoryEntries($third,4),'denied');
as09Manager();
foreach ([false,1.5,'01',' 1','+1',[],0,-1,'2147483648'] as $invalid) { as09Refuse(fn()=>$scores->GetInvitationService()->inviteJudge($invalid,4,$head['judge_id'],bin2hex(random_bytes(16))),'invalid_request'); }
as09Refuse(fn()=>$scores->GetInvitationService()->inviteJudge($third,999,$head['judge_id'],bin2hex(random_bytes(16))));
$GLOBALS['CMS_ADMIN_PAGE']=false; $store->current=17; $regionService->current=4; as09Refuse(fn()=>$scores->GetInvitationService()->inviteJudge($third,4,$head['judge_id'],bin2hex(random_bytes(16))),'denied');
as09Manager(); $scores->allowed=false; as09Refuse(fn()=>$scores->GetInvitationService()->inviteJudge($third,4,$head['judge_id'],bin2hex(random_bytes(16))),'denied');
echo 'Stage 09 real actors/Head/exclusion security: '.$GLOBALS['aej_checks']." checks passed.\n";
