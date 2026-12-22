<?php
require __DIR__.'/support/native.php';
if (getenv('ASC_WORKER_MODE')) {
    $db->Execute('SET SESSION innodb_lock_wait_timeout=1'); echo "ready\n"; flush();
    try {
        if (getenv('ASC_WORKER_MODE')==='maintenance') { $scores->GetTransactionCoordinator()->prepareUninstall(); }
        else { $scores->GetTransactionCoordinator()->run(function($tx) use($module) { $module->GetJudgingService()->lockEventContext($tx,(int)getenv('ASC_WORKER_EVENT')); }); }
        echo "unexpected success\n";
    } catch(Throwable $e) {
        $cause=$e; while($cause->getPrevious()) { $cause=$cause->getPrevious(); }
        if ((int)$cause->getCode()!==1205) { throw $e; } echo "blocked\n";
    } exit;
}
ascPrepare(); $event=ascEvent();
foreach (['event','maintenance'] as $mode) {
    $scores->GetTransactionCoordinator()->run(function($tx) use($module,$event,$mode,$assets) {
        $module->GetJudgingService()->lockEventContext($tx,$event);
        $env=getenv(); $env['AEJ_WORKER_PREFIX']=cms_db_prefix(); $env['ASC_FIXTURE_ASSETS']=$assets; $env['ASC_WORKER_MODE']=$mode; $env['ASC_WORKER_EVENT']=(string)$event;
        $process=proc_open([PHP_BINARY,__FILE__],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env,['bypass_shell'=>true]);
        if (!is_resource($process)) { throw new RuntimeException('Cannot start native fixture worker'); }
        fclose($pipes[0]); $ready=trim((string)fgets($pipes[1])); $result=trim(stream_get_contents($pipes[1])); $errors=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $status=proc_close($process);
        ascCheck($ready==='ready' && $result==='blocked' && $status===0 && $errors==='','Independent '.$mode.' exclusion: '.$errors.$result);
    });
}
$scores->GetTransactionCoordinator()->run(function($tx) use($module,$event) { ascCheck($module->GetJudgingService()->lockEventContext($tx,$event)['event_id']===$event,'Lock available after commit'); });
$second=ascEvent();
$scores->GetTransactionCoordinator()->run(function($tx) use($module,$coord,$scores,$event,$second) {
    $firstContext=$module->GetJudgingService()->lockEventContext($tx,$event); $secondContext=$module->GetJudgingService()->lockEventContext($tx,$second);
    $first=$coord->bindCategory($tx,$coord->lockCategory($tx,$firstContext,4),str_repeat('c',32));
    $other=$coord->bindCategory($tx,$coord->lockCategory($tx,$secondContext,4),str_repeat('d',32));
    ascSession($event,$first['binding_key']); ascSession($second,$other['binding_key']);
    $scores->GetJudgingParticipantProvider()->lockCategoryState($tx,$other);
    ascRefuse(static function() use($scores,$tx,$first) { $scores->GetJudgingParticipantProvider()->lockCategoryState($tx,$first); },'stale_version');
});
echo 'Stage 08 races: '.$GLOBALS['aej_checks']." checks passed; independent actual-driver connections.\n";
