<?php
require __DIR__.'/support/stage09.php';
$judge = as09NewJudge('HTTP');
$event = ascEvent();
$entry = as09Entry($event);
$invitation = $scores->GetInvitationService()->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16)));
as09Login($judge);
$card = $scores->GetInvitationService()->acceptInvitation($invitation['assignment_id'],bin2hex(random_bytes(16)))['card_id'];
$ref = $module->GetJudgingService()->getCategoryRecipe($event,4)['questions'][0]['reference_id'];
$socket = stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
if (!$socket) { throw new RuntimeException($error); }
$address = stream_socket_get_name($socket,false);
fclose($socket);
$env = getenv();
$env['AEJ_WORKER_PREFIX'] = cms_db_prefix();
$env['ASC_FIXTURE_ASSETS'] = $assets;
$env['AS09_HTTP_FIXTURE'] = '1';
$env['AS09_HTTP_JUDGE'] = (string)$judge['judge_id'];
$http = proc_open([PHP_BINARY,'-S',$address,__DIR__.'/support/stage10_http.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env,['bypass_shell'=>true]);
if (!is_resource($http)) { throw new RuntimeException('Cannot start scoring HTTP fixture'); }
register_shutdown_function(static function () use ($http,$pipes) {
    proc_terminate($http);
    foreach ($pipes as $pipe) { fclose($pipe); }
    proc_close($http);
});
for ($i=0;$i<100;++$i) {
    $connection = @stream_socket_client('tcp://'.$address,$errno,$error,0.1);
    if ($connection) { fclose($connection); break; }
    usleep(20000);
}
ascCheck($i<100,'Scoring HTTP fixture started');
$cookie = '';
$request = static function (string $action,array $fields=[],bool $post=false) use ($address,&$cookie) {
    $settings = ['ignore_errors'=>true,'timeout'=>120,'header'=>$cookie,'follow_location'=>0];
    if ($post) {
        $settings['method']='POST';
        $settings['content']=http_build_query($fields);
        $settings['header'].="Content-Type: application/x-www-form-urlencoded\r\n";
    }
    $body = file_get_contents('http://'.$address.'/?'.http_build_query(['action'=>$action]+($post?[]:$fields)),false,stream_context_create(['http'=>$settings]));
    foreach ($http_response_header as $header) {
        if (preg_match('/^Set-Cookie: ([^;]+)/i',$header,$match)) { $cookie = 'Cookie: '.$match[1]."\r\n"; }
    }
    return [$body,implode("\n",$http_response_header)];
};
$tokens = static function (string $html): array {
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $values = [];
    foreach ($dom->getElementsByTagName('input') as $input) { $values[$input->getAttribute('name')] = $input->getAttribute('value'); }
    return array_intersect_key($values,['xt_csrf_name'=>1,'xt_csrf_token'=>1]);
};
$fields = ['m1_card_id'=>$card,'m1_entry_id'=>$entry];
[$html,$headers] = $request('score_entry',$fields);
ascCheck(str_contains($headers,'200 OK') && str_contains($headers,'private, no-store') && str_contains($html,'data-awards-score-editor'),'Authorized editor delivers private page and autosave hook');
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xp = new DOMXPath($dom);
$auto = $xp->query('//*[@data-score-token]')->item(0);
$form = $xp->query('//*[@data-score-form]/form')->item(0);
$autoToken = $tokens($dom->saveHTML($auto));
$manualToken = $tokens($dom->saveHTML($form));
ascCheck($autoToken!==$manualToken && count($autoToken)===2 && count($manualToken)===2,'Actual XT autosave and manual token pairs are independent');
$expected = $scores->GetScoringService()->getOwnCard($card);
$params = $fields+['m1_edit_version'=>$expected['edit_version'],'m1_generation'=>$expected['generation']];
$mark = ['entry_id'=>$entry,'question_reference_id'=>$ref,'content_revision'=>'1','mark'=>0];
[$body,$headers] = $request('autosave_scores',$params+['m1_score_patch'=>json_encode(['marks'=>[$mark]])]+$autoToken,true);
$saved = json_decode($body,true);
ascCheck(str_contains($headers,'200 OK') && str_contains($headers,'application/json') && str_contains($headers,'private, no-store') &&
    $saved['ok']===true && $saved['edit_version']===(string)($expected['edit_version']+1) && $tokens($saved['csrf_fields'])!==$autoToken
    && $saved['scored_entry_count']===1 && !$saved['wow_allocated'] &&
    $saved['feedback_required_entry_ids']===[] && $saved['feedback_heading']==='',
    'Private JSON acknowledges the fully scored zero, keeps feedback closed and rotates the accepted token');
[$body,$headers] = $request('autosave_scores',$params+['m1_score_patch'=>json_encode(['marks'=>[$mark]])]+$autoToken,true);
ascCheck(str_contains($headers,'403 Forbidden') && json_decode($body,true)['code']==='expired','Consumed autosave token refuses replay');
$staleToken = $tokens($saved['csrf_fields']);
[$body,$headers] = $request('autosave_scores',$params+['m1_score_patch'=>json_encode(['marks'=>[$mark]])]+$staleToken,true);
$stale = json_decode($body,true);
ascCheck(str_contains($headers,'409 Conflict') && $stale['code']==='stale_version' && $tokens($stale['csrf_fields'])!==$staleToken,
    'A fresh token with a stale version cannot overwrite the saved draft');
$params['m1_edit_version'] = $saved['edit_version'];
[$body,$headers] = $request('autosave_scores',$params+['m1_score_patch'=>json_encode(['feedback'=>[
    ['entry_id'=>$entry,'text'=>'Attempted before wow']
]])]+$tokens($stale['csrf_fields']),true);
ascCheck(str_contains($headers,'400 Bad Request') && json_decode($body,true)['code']==='invalid_request' &&
    $scores->GetScoringService()->getOwnCard($card)['feedback']===[],
    'Private JSON refuses a direct feedback write before a wow award');
[$html,$headers] = $request('save_scores',$params+['m1_content_revision'=>'1','m1_marks'=>[$ref=>'0'],
    'm1_wow_points'=>'3','m1_intent'=>'wow']+$manualToken,true);
$awarded = $scores->GetScoringService()->getOwnCard($card);
ascCheck(str_contains($headers,'200 OK') && $awarded['wow']['points']===3 &&
    $awarded['feedback_required_entry_ids']===[$entry] && str_contains($html,'First place · 3 points'),
    'The ordinary wow form unlocks the eligible feedback editor and shows the updated total');
$params['m1_edit_version'] = $awarded['edit_version'];
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xp = new DOMXPath($dom);
$manualToken = $tokens($dom->saveHTML($xp->query('//*[@data-score-form]/form')->item(0)));
$feedback = "The evidence supported the entry.\nThe strongest part was the business model.";
[$html,$headers] = $request('save_scores',$params+['m1_content_revision'=>'1','m1_marks'=>[$ref=>'0013'],
    'm1_feedback'=>$feedback,'m1_intent'=>'score']+$manualToken,true);
$cardView = $scores->GetScoringService()->getOwnCard($card);
ascCheck(str_contains($headers,'303 See Other') && preg_match('/^Location: .*action=category&.*event_id='.$event.'&category_id=4$/mi',$headers) &&
    $cardView['marks'][$entry][$ref]===13 && $cardView['feedback'][$entry]===$feedback,
    'Without JavaScript, Save and Return saves both the normalized mark and multiline feedback before returning');
[$html,$headers] = $request('portal',['m1_dashboard_tab'=>'profile']);
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xp = new DOMXPath($dom);
$form = $xp->query('//form[input[@name="m1_profile_operation" and @value="save_profile"]]')->item(0);
ascCheck(str_contains($headers,'200 OK') && str_contains($headers,'private, no-store') && $form!==null &&
    str_contains($html,'Welcome back, Test') && str_contains($html,'/page/26'),'The private dashboard sends a named welcome, real profile POST and training link');
$version = $xp->query('input[@name="m1_edit_version"]',$form)->item(0)->getAttribute('value');
[$html,$headers] = $request('update_dashboard_profile',['m1_profile_operation'=>'save_profile','m1_first_name'=>'Avery',
    'm1_last_name'=>'HTTP','m1_edit_version'=>$version]+$tokens($dom->saveHTML($form)),true);
ascCheck(str_contains($headers,'200 OK') && str_contains($html,'Welcome back, Avery') &&
    str_contains($html,'value="save_profile"') && $judges->GetDashboardProfileService()->getCurrentFirstName()==='Avery',
    'The normal profile POST stays in the tab and changes the owner record');
echo 'Stage 10 private HTTP, manual fallback and profile tab: '.$GLOBALS['aej_checks']." checks passed.\n";
