<?php
require __DIR__.'/support/stage09.php';
if (getenv('AS09_RACE_EVENT')) {
    $judgeId=(int)getenv('AS09_RACE_JUDGE'); $row=$judges->GetRepository()->find($judgeId);
    $store->users[(int)$row['mams_user_id']]=['email'=>$row['canonical_email'],'groups'=>[$store->groups['awardsJudges']],'eligible'=>true];
    as09Manager(); echo "ready\n"; flush(); fgets(STDIN);
    try { $result=$scores->GetInvitationService()->inviteJudge((int)getenv('AS09_RACE_EVENT'),4,$judgeId,getenv('AS09_RACE_OPERATION')); echo json_encode(['ok'=>true,'result'=>$result])."\n"; }
    catch (Throwable $e) { if (!method_exists($e,'getReasonCode')) { throw $e; } $causes=[]; for ($cause=$e;$cause;$cause=$cause->getPrevious()) { $causes[]=[get_class($cause),$cause->getCode()]; } echo json_encode(['ok'=>false,'reason'=>$e->getReasonCode(),'causes'=>$causes])."\n"; } exit;
}
$judge=as09NewJudge('Race');
foreach ([false,true] as $sameOperation) {
    $event=ascEvent(); $operation=bin2hex(random_bytes(16)); $workers=[];
    try {
        for ($n=0;$n<2;$n++) {
            $env=getenv(); $env['AEJ_WORKER_PREFIX']=cms_db_prefix(); $env['ASC_FIXTURE_ASSETS']=$assets;
            $env['AS09_RACE_EVENT']=(string)$event; $env['AS09_RACE_JUDGE']=(string)$judge['judge_id']; $env['AS09_RACE_OPERATION']=$sameOperation?$operation:bin2hex(random_bytes(16));
            $process=proc_open([PHP_BINARY,__FILE__],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env,['bypass_shell'=>true]);
            if (!is_resource($process)) { throw new RuntimeException('Cannot start isolated race worker'); } $workers[]=[$process,$pipes];
        }
        foreach ($workers as [$process,$pipes]) { ascCheck(trim((string)fgets($pipes[1]))==='ready','Race worker uses actual owner facades'); }
        foreach ($workers as [$process,$pipes]) { fwrite($pipes[0],"go\n"); fclose($pipes[0]); }
        $results=[];
        foreach ($workers as [$process,$pipes]) {
            $result=json_decode(trim(stream_get_contents($pipes[1])),true); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($process);
            ascCheck($code===0 && $error==='' && is_array($result),'Independent native race completed: '.$error); $results[]=$result;
        }
        $workers=[];
        if ($sameOperation) {
            $successful=array_values(array_filter($results,static fn($r)=>$r['ok']));
            ascCheck(count($successful)>=1,'Concurrent exact operation commits a result');
            foreach ($results as $result) { ascCheck($result['ok']?$result['result']===$successful[0]['result']:$result['reason']==='stale_version','Concurrent response is same result or known rollback/reload'); }
            ascCheck($scores->GetInvitationService()->inviteJudge($event,4,$judge['judge_id'],$operation)===$successful[0]['result'],'Explicit identity reconciliation returns original committed result');
        }
        else { ascCheck(count(array_filter($results,static fn($r)=>$r['ok']))===1 && count(array_filter($results,static fn($r)=>($r['reason'] ?? '')==='stale_version'))===1,'Concurrent different invitations create one live assignment: '.json_encode($results)); }
        ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('assignments').' a JOIN '.AwardsScoresContract::table('categories').' s ON s.session_id=a.session_id WHERE s.event_id=?',[$event])===1,'One real assignment per race');
        ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('outbox').' o JOIN '.AwardsScoresContract::table('categories').' s ON s.session_id=o.session_id WHERE s.event_id=?',[$event])===1,'One queued message per race');
    } finally { foreach ($workers as [$process,$pipes]) { if (is_resource($process)) { proc_terminate($process); } foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } } if (is_resource($process)) { proc_close($process); } } }
}
echo 'Stage 09 actual-driver invitation races: '.$GLOBALS['aej_checks']." checks passed.\n";
