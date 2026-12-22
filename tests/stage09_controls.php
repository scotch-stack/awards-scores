<?php
require __DIR__.'/support/stage09.php';
function as09Form(string $html,string $action,array $extra=[]): array {
    $dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom); $forms=$xp->query('//form[@action="'.$action.'"]');
    if (!$forms->length) { throw new RuntimeException('Missing '.$action.' form'); } $post=[];
    foreach ($xp->query('.//input[@type="hidden"]',$forms->item(0)) as $input) { $post[$input->getAttribute('name')]=$input->getAttribute('value'); }
    return array_replace($post,$extra);
}
function as09Params(array $post): array {
    $params=[]; foreach ($post as $key=>$value) { if (strpos($key,'m1_')===0) { $params[substr($key,3)]=$value; } } return $params;
}
$judge=as09NewJudge(); $event=ascEvent(); $_SERVER['REQUEST_METHOD']='GET';
[$status,$html]=as09Action('manage',['event_id'=>$event]); ascCheck($status===200 && strpos($html,'Invite judge')!==false,'Real management Smarty renders');
$post=as09Form($html,'invite',['m1_category_id'=>4,'m1_judge_id'=>$judge['judge_id']]); $_POST=$post;
ascCheck(as09Action('invite',as09Params($post))[0]===403,'GET cannot invite');
$_SERVER['REQUEST_METHOD']='POST'; $_POST=[]; ascCheck(as09Action('invite',as09Params($post))[0]===403,'Missing XT token cannot invite');
$_POST=$post; $_POST['xt_csrf_token']='forged'; ascCheck(as09Action('invite',as09Params($post))[0]===403,'Forged token denied');
[$status,$html]=as09Action('manage',['event_id'=>$event]); $_POST=as09Form($html,'invite',['m1_category_id'=>4,'m1_judge_id'=>$judge['judge_id']]); $good=$_POST;
ascCheck(as09Action('invite',as09Params($good))[0]===200,'Real issued operation and native token create invitation');
[$status,$queued]=as09Action('manage',['event_id'=>$event]); ascCheck($status===200 && strpos($queued,'Invitation notification: pending')!==false,'Actual outbox pending status is visible to management');
$_POST=$good; ascCheck(as09Action('invite',as09Params($good))[0]===403,'Consumed XT token cannot replay');
$a=$db->GetRow('SELECT * FROM '.AwardsScoresContract::table('assignments'));
$count=$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('assignments'));
$_POST=as09PostToken(); ascCheck(as09Action('invite',['event_id'=>$event,'category_id'=>4,'judge_id'=>$judge['judge_id'],'operation_id'=>str_repeat('a',32)])[0]===403,'Unissued operation refuses');
$scores->allowed=false; ascCheck(as09Action('manage',['event_id'=>$event])[0]===403,'Scores management permission required'); $scores->allowed=true;
$GLOBALS['CMS_ADMIN_PAGE']=false; $store->current=17; $regionService->current=4; ascCheck(as09Action('manage',['event_id'=>$event])[0]===403,'Foreign current Region denied');
as09Login($judge); $_SERVER['REQUEST_METHOD']='GET'; [$status,$html]=as09Action('portal');
ascCheck($status===200 && strpos($html,'Accept category')!==false && strpos($html,'Private &lt;answer&gt;')===false,'Real judge portal shows own pending response');
$_SERVER['REQUEST_METHOD']='POST'; $_POST=as09Form($html,'accept'); ascCheck(as09Action('accept',as09Params($_POST))[0]===200,'Real judge acceptance form works');
ascCheck($db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('assignments'))===$count,'Responses do not create extra invitation');
foreach (['score','get_card','submit','confirm','replace','close'] as $route) { ascCheck(as09Action($route,['card_id'=>1])[0]===404,'Later route refused '.$route); }
as09Manager();
$scores->GetSettingsService()->save(23,$scores->GetActorResolver()->resolveCentralAdmin(),23);
as09Login($judge); [$status,$html]=as09Action('portal'); ascCheck($status===200 && strpos($html,'My profile and NDA/terms')!==false && strpos($html,'&amp;amp;')===false,'Published Judges routes single escaped');
$template=$scores->GetTemplateService()->load('','portal'); $template->set_content('Custom portal preserved'); $template->save();
as09Manager(); $settings=$scores->GetSettingsService()->getSettings(); $lifecycle->run('upgrade'); $lifecycle->run('upgrade');
ascCheck($scores->GetTemplateService()->load('','portal')->get_content()==='Custom portal preserved' && $scores->GetSettingsService()->getSettings()===$settings,'Actual repeated populated upgrade preserves new defaults/settings');
as09Refuse(fn()=>$scores->GetTemplateService()->load('Awards Scores foundation notice','portal'),'invalid_request');
ContentOperations::$pages[23]->external=true; as09Refuse(fn()=>$scores->GetPortalService()->judgeLinks(),'configuration_required'); ContentOperations::$pages[23]->external=false;
echo 'Stage 09 controls/templates/preserving upgrade: '.$GLOBALS['aej_checks']." checks passed.\n";
