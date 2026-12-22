<?php
require __DIR__.'/support/native.php'; require __DIR__.'/support/design_manager.php'; $lifecycle->run('install');
require $aejProject.'/lib/smarty/Smarty.class.php'; $compile=$assets.'/smarty'; mkdir($compile);
$GLOBALS['asc_smarty']=new Smarty(); $GLOBALS['asc_smarty']->setCompileDir($compile);
define('CMS_ROOT_PATH',$aejProject);
require_once $aejProject.'/lib/classes/internal/class.CMS_Fixed_Resource_Custom.php';
require_once $aejProject.'/lib/classes/internal/class.CMSModuleDbTemplateResource.php';
$GLOBALS['asc_smarty']->registerResource('module_file_tpl',new CMSModuleFileTemplateResource());
function ascAction(string $action,array $params=[]): array {
    global $scores; http_response_code(200); ob_start(); $scores->DoAction($action,'m1_',$params,23); return [http_response_code(),ob_get_clean()];
}
function ascToken(): array {
    [, $html]=ascAction('defaultadmin'); preg_match('/name="xt_csrf_name" value="([^"]+)"/',$html,$name); preg_match('/name="xt_csrf_token" value="([^"]+)"/',$html,$token);
    return ['xt_csrf_name'=>$name[1],'xt_csrf_token'=>$token[1]];
}
[$status,$html]=ascAction('defaultadmin');
ascCheck($status===200 && strpos($html,'Ready')!==false && strpos($html,'Entries are available after entries close')!==false,'Actual controller/Smarty admin shows readiness and dated access');
$dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom);
ascCheck($xp->query('//form')->length===2 && $xp->query('//input[@name="xt_csrf_name"]')->length===1,'Settings mutation token and separate management navigation');
$before=$scores->preferences; $_SERVER['REQUEST_METHOD']='GET'; $_POST=ascToken();
ascCheck(ascAction('save_settings',['portal_page_id'=>23])[0]===403 && $scores->preferences===$before,'GET refuses mutation');
$_SERVER['REQUEST_METHOD']='POST'; $_POST=[]; cmsms()->config['ignore_xt_csrf']=true;
ascCheck(ascAction('save_settings',['portal_page_id'=>23])[0]===403,'Absent token refuses configured bypass');
$_POST=ascToken(); $_POST['xt_csrf_token']='forged';
ascCheck(ascAction('save_settings',['portal_page_id'=>23])[0]===403,'Forged token refuses');
$_POST=ascToken(); $replay=$_POST;
ascCheck(ascAction('save_settings',['portal_page_id'=>'23'])[0]===200 && $scores->GetSettingsService()->getSettings()['portal_page_id']===23,'Valid native token saves');
$_POST=$replay; ascCheck(ascAction('save_settings',['portal_page_id'=>0])[0]===403,'Consumed token refuses replay');
$_POST=ascToken(); ascCheck(ascAction('save_settings',['portal_page_id'=>['bad']])[0]===400,'Raw malformed page ID refuses');
$_POST=ascToken(); ascCheck(ascAction('save_settings',['portal_page_id'=>999])[0]===400,'Nonexistent page refuses');
$scores->allowed=false;
ascCheck(ascAction('defaultadmin')[0]===403 && !$scores->VisibleToAdminUser(),'Permission denies menu and direct route');
ascCheck(ascAction('save_settings',['portal_page_id'=>0])[0]===403,'Permission denies direct POST'); $scores->allowed=true;
foreach (['score','submit','close','unknown'] as $action) { ascCheck(ascAction($action)[0]===404,'Unbuilt route cannot fall through '.$action); }
$GLOBALS['CMS_ADMIN_PAGE']=false; $store->current=0;
ascCheck(ascAction('default')[1]==='','Anonymous portal embed is empty');
$judge=ajCreateJudge(); ajAccept($judge); $store->current=21;
$regionService->current=0;
$scores->GetPortalService()->invitations();
[$status,$html]=ascAction('default');
ascCheck($status===200 && strpos($html,'No category invitations')!==false && strpos($html,'AE-')===false &&
    strpos($html,'Open my scorecard')===false,'Judge sees early portal, no invented assignment (HTTP '.$status.'): '.strip_tags($html));
ascCheck(strpos($html,'<style')===false && strpos($html,'stylesheet')===false,'Frontend uses hosting stylesheet');
ascCheck(ascAction('default',['template'=>'Foreign notice'])[0]===503,'Missing named template refuses safely');
echo 'Stage 08 controls: '.$GLOBALS['aej_checks']." checks passed.\n";
