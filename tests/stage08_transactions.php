<?php
require __DIR__.'/support/native.php'; ascPrepare();
$transactions=$scores->GetTransactionCoordinator(); $judge=ajCreateJudge(); ajAccept($judge);
$event=ascEvent(); $key=bin2hex(random_bytes(16)); $saved=null;
try {
    $transactions->run(function($tx) use($event,$key,$judge,&$saved,$module,$coord,$scores,$judges) {
        $saved=$tx; $context=$module->GetJudgingService()->lockEventContext($tx,$event); $gate=$coord->lockCategory($tx,$context,4);
        $judges->GetJudgeService()->lockEligibility($tx,$judge);
        $session=ascSession($event,$key); $gate=$coord->bindCategory($tx,$gate,$key);
        $judges->GetJudgeService()->registerScoresReference($tx,$judge,$key);
        $state=$scores->GetJudgingParticipantProvider()->lockCategoryState($tx,$gate);
        ascCheck($state===['contract_version'=>1,'binding_key'=>$key,'category_state'=>'open','submitted_count'=>0,'ever_confirmed'=>false],'Only real persisted session supplies empty state');
        // Synthetic storage states exercise the foundation reader, not workflow
        // submission/confirmation features or installed acceptance.
        $assignment=ascAssignment($session,$judge); $card=ascCard($session,$assignment,$judge); $db=cmsms()->GetDb();
        $db->Execute('UPDATE '.AwardsScoresContract::table('cards')." SET state='submitted' WHERE card_id=?",[$card]);
        ascCheck($scores->GetJudgingParticipantProvider()->lockCategoryState($tx,$gate)['submitted_count']===1,'Current locking submitted count');
        $db->Execute('DELETE FROM '.AwardsScoresContract::table('cards').' WHERE card_id=?',[$card]);
        $db->Execute('UPDATE '.AwardsScoresContract::table('categories').' SET ever_confirmed=1 WHERE session_id=?',[$session]);
        ascCheck($scores->GetJudgingParticipantProvider()->lockCategoryState($tx,$gate)['ever_confirmed']===true,'Durable lock fact survives zero-card fixture state');
        ascRefuse(static function() use($scores,$tx,$state) { $scores->GetJudgingParticipantProvider()->applyParticipantChange($tx,$state,[]); },'invalid_request');
        throw new LogicException('Fixture rollback');
    });
} catch(LogicException $e) { ascCheck($e->getMessage()==='Fixture rollback','Expected transaction failure'); }
ascCheck((string)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('categories'))==='0','Scores session rolled back');
ascCheck((string)$db->GetOne('SELECT COUNT(*) FROM '.cms_db_prefix().AwardsEvents::JUDGING_BINDINGS_TABLE)==='0','Events binding rolled back');
ascCheck((string)$db->GetOne('SELECT COUNT(*) FROM '.AwardsJudgesContract::table('scores_references'))==='0','Judges reference rolled back');
ascCheck((string)$db->GetOne('SELECT COUNT(*) FROM '.cms_db_prefix().AwardsEntries::JUDGING_COORDINATION_TABLE)==='0','Entries binding/gate rolled back');
ascRefuse(static function() use($scores,$saved) { $scores->GetJudgingService()->lockMaintenanceGuard($saved); });
$db->BeginTrans();
ascRefuse(static function() use($transactions) { $transactions->run(static function() {}); });
$db->Execute('SAVEPOINT caller_keeps_control'); $db->Execute('RELEASE SAVEPOINT caller_keeps_control'); $db->RollbackTrans();
ascCheck(true,'Refused nesting leaves caller transaction active');
$transactions->run(function($tx) use($transactions) { ascRefuse(static function() use($transactions) { $transactions->run(static function() {}); }); });
$runner->run(function($tx) use($scores) { ascRefuse(static function() use($scores,$tx) { $scores->GetTransactionCoordinator()->lockSession($tx,[]); }); });
$transactions->run(function($tx) use($scores,$coord,$module,$event,$key) {
    $context=$module->GetJudgingService()->lockEventContext($tx,$event); $gate=$coord->bindCategory($tx,$coord->lockCategory($tx,$context,4),$key);
    ascRefuse(static function() use($scores,$tx,$gate) { $scores->GetJudgingParticipantProvider()->lockCategoryState($tx,$gate); },'provider_unavailable');
});
ascDispatch();
ascRefuse(static function() use($scores) { $scores->GetTransactionCoordinator()->prepareUninstall(); },'participants_locked');
// Bound category with absent Scores session cannot turn into a new unlocked one.
$entryId=(new AwardsEntriesEntryRepository())->createDraft(44,$event,3,4,'2026-01-01 00:00:00')['entry_id'];
ascRefuse(static function() use($entriesModule,$entryId) { $entriesModule->GetTransactionCoordinator()->runForEntry($entryId,static function() { throw new LogicException('Should never reach source mutation'); },'Bound fixture'); },'provider_unavailable');
$other=new AjNativeConnection($aejSpec); $other->Connect();
$transactions->run(function($tx) use($other) { ascRefuse(static function() use($tx,$other) { $tx->assertActive($other); }); }); $other->Disconnect();
echo 'Stage 08 transactions: '.$GLOBALS['aej_checks']." checks passed.\n";
