<?php
/** Child-only HTTP transport; collision-checked disposable prefix is mandatory. */
if (PHP_SAPI!=='cli-server' || getenv('AS09_HTTP_FIXTURE')!=='1' || !preg_match('/^aej[a-f0-9]{10}_$/D',(string)getenv('AEJ_WORKER_PREFIX')) || !getenv('AS09_HTTP_JUDGE')) { http_response_code(404); exit; }
// Fixture schema/Design Manager bootstrap is not part of installed delivery.
set_time_limit(0);
require __DIR__.'/stage09.php';
$row=$judges->GetRepository()->find((int)getenv('AS09_HTTP_JUDGE'));
$store->users[(int)$row['mams_user_id']]=['email'=>$row['canonical_email'],'groups'=>[$store->groups['awardsJudges']],'eligible'=>true];
as09Login(['mams_user_id'=>(int)$row['mams_user_id']]);
if (isset($_GET['denied'])) { $store->current=0; }
$entriesModule->SetPreference(AwardsEntries::EVIDENCE_STORAGE_ROOT_PREFERENCE,getenv('AS09_HTTP_STORAGE'));
$started=microtime(true);
register_shutdown_function(static function() use($started) {
    $root=realpath((string)getenv('ASC_FIXTURE_ASSETS'));
    if ($root && preg_match('/^aj-foundation-[a-f0-9]{12}$/D',basename($root)) && realpath(dirname($root))===realpath(sys_get_temp_dir())) {
        file_put_contents($root.'/stage09_http_times.log',round(microtime(true)-$started,3)."\n",FILE_APPEND|LOCK_EX);
    }
});
$entriesModule->DoAction('judging_evidence','cntnt01',[],23);
