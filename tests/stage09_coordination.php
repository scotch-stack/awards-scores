<?php
require __DIR__.'/support/stage09.php';
$judge=as09NewJudge(); $event=ascEvent(); $inv=$scores->GetInvitationService();
$a=$inv->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16))); as09Login($judge); $card=$inv->acceptInvitation($a['assignment_id'],bin2hex(random_bytes(16)))['card_id']; as09Manager();
$first=as09Entry($event,'In review'); $second=as09Entry($event,'In review');
$gateway=new class($module) {
    private $events; public function __construct($events) { $this->events=$events; }
    public function getEntryReadyRecipe($event,$category) { $r=$this->events->GetJudgingService()->getCategoryRecipe($event,$category); return ['event'=>$r['event'],'category'=>$r['category']+['snapshot_price'=>'0.00']]; }
};
$contacts=new class { public function recordEntryActivity($data) {} };
$lifecycle=new AwardsEntriesLifecycleService($entriesModule,$entriesModule->GetEntryAuthorizationService(),$gateway,$contacts,null,null,null,null,null,null,null,null,$entriesModule->GetTransactionCoordinator());
$actor=AwardsEntriesActor::centralAdmin(7); $lifecycle->approve($actor,$first);
$gate=$db->GetRow('SELECT generation FROM '.cms_db_prefix().AwardsEntries::JUDGING_COORDINATION_TABLE.' WHERE event_id=?',[$event]);
$session=$db->GetRow('SELECT generation,ever_confirmed FROM '.AwardsScoresContract::table('categories').' WHERE event_id=?',[$event]);
$cardRow=$db->GetRow('SELECT generation,edit_version FROM '.AwardsScoresContract::table('cards').' WHERE card_id=?',[$card]);
ascCheck((int)$gate['generation']===2 && $session['generation']===$gate['generation'] && $cardRow['generation']===$gate['generation'] && (int)$cardRow['edit_version']===2,'Real approval advances owner/session/card together');
$lifecycle->returnForChanges($actor,$first,'other','Please revise','Judge-ready');
ascCheck((int)$db->GetOne('SELECT generation FROM '.AwardsScoresContract::table('categories').' WHERE event_id=?',[$event])===3,'Real removal remains live without a mark freeze');
$before=(new AwardsEntriesEntryRepository())->findById($second);
$db->fault=static fn($sql)=>strpos($sql,'INSERT INTO '.cms_db_prefix().AwardsEntries::TRANSITION_HISTORY_TABLE)===0;
try { $lifecycle->approve($actor,$second); throw new LogicException('Expected injected rollback'); } catch (RuntimeException $e) { ascCheck(!($e instanceof LogicException),'Injected source failure'); } $db->fault=null;
ascCheck((new AwardsEntriesEntryRepository())->findById($second)===$before && (int)$db->GetOne('SELECT generation FROM '.AwardsScoresContract::table('categories').' WHERE event_id=?',[$event])===3,'Source/session/card rollback is atomic');
CMSMSExt\XTModule::$dispatch=null; as09Refuse(fn()=>$lifecycle->approve($actor,$second),'provider_unavailable'); as09Dispatch();
$lifecycle->approve($actor,$second); as09Login($judge);
ascCheck(array_column($entriesModule->GetJudgingService()->listCategoryEntries($event,4)['entries'],'entry_id')===[$second],'New approval appears on actual assigned reload');
as09Manager(); as09Refuse(fn()=>$scores->GetTransactionCoordinator()->prepareUninstall(),'participants_locked');
ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('marks'))===0 && (int)$session['ever_confirmed']===0,'No score-writing or confirmation delivered');
echo 'Stage 09 real live coordination: '.$GLOBALS['aej_checks']." checks passed.\n";
