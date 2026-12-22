<?php
/** Local HTTP fixture with real XT JSON transport and isolated session files. */
if (PHP_SAPI!=='cli-server' || getenv('AS09_HTTP_FIXTURE')!=='1' || !preg_match('/^aej[a-f0-9]{10}_$/D',(string)getenv('AEJ_WORKER_PREFIX')) || !getenv('AS09_HTTP_JUDGE')) {
    http_response_code(404);
    exit;
}
set_time_limit(0);
require __DIR__.'/stage09.php';
session_save_path($assets);
session_start();
$row = $judges->GetRepository()->find((int)getenv('AS09_HTTP_JUDGE'));
$store->users[(int)$row['mams_user_id']] = ['email'=>$row['canonical_email'],'groups'=>[$store->groups['awardsJudges']],'eligible'=>true];
as09Login(['mams_user_id'=>(int)$row['mams_user_id']]);
$action = $_GET['action'] ?? 'score_entry';
$params = [];
foreach ($_POST + $_GET as $name=>$value) {
    if (str_starts_with($name,'m1_')) { $params[substr($name,3)] = $value; }
}
$scores->DoAction($action,'m1_',$params,23);
