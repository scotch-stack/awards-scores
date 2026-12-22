<?php
/** Actual owner services and native driver/DM; isolated login/mail/page transport. */
require __DIR__.'/native.php'; require __DIR__.'/design_manager.php';
require_once $aejProject.'/lib/smarty/Smarty.class.php';
ascPrepare(); $scores->GetTemplateService()->ensure(); $judges->GetTemplateService()->ensure();
$GLOBALS['asc_smarty']=new Smarty(); $compile=$assets.'/smarty'; if (!is_dir($compile)) { mkdir($compile); } $GLOBALS['asc_smarty']->setCompileDir($compile);
if (!defined('CMS_ROOT_PATH')) { define('CMS_ROOT_PATH', $aejProject); }
require_once $aejProject.'/lib/classes/internal/class.CMS_Fixed_Resource_Custom.php';
require_once $aejProject.'/lib/classes/internal/class.CMSModuleDbTemplateResource.php';
cmsms()->config['assets_path']=$assets;
$GLOBALS['asc_smarty']->registerResource('module_file_tpl',new CMSModuleFileTemplateResource());

cmsms()->config['root_url']='https://awards.test'; cmsms()->config['uploads_url']='https://awards.test/uploads';
foreach ([23,24,25,26,27] as $pageId) {
    ContentOperations::$pages[$pageId]=new class($pageId) {
        private $id; public $active=true; public $external=false;
        public function __construct($id) { $this->id=$id; }
        public function Active() { return $this->active; }
        public function Type() { return in_array($this->id,[23,26],true)?'mams_protected_page':'content'; }
        public function IsPermitted() { return true; }
        public function GetURL() { return ($this->external?'https://foreign.test':'https://awards.test').'/page/'.$this->id; }
    };
}
$pages=new AwardsJudgesPageService($judges,static function($id) { return ContentOperations::$pages[$id] ?? null; });
$services=(new ReflectionProperty($judges,'services'))->getValue($judges); $services['pages']=$pages;
(new ReflectionProperty($judges,'services'))->setValue($judges,$services);
foreach (['portal_page_id'=>23,'confirmation_page_id'=>27,'nda_page_id'=>24,'terms_page_id'=>25,'training_page_id'=>26] as $key=>$value) { $judges->SetPreference($key,(string)$value); }
$eventMams=new AwardsEventsMamsAdapter(); aejSet($eventMams,'checked',true); aejSet($eventMams,'mams',$api);
$eventRegions=new class($regionService) {
    private $regions; public function __construct($regions) { $this->regions=$regions; }
    public function getAdminRegion($id,$active) { return $this->regions->getActiveRegionById($id); }
    public function resolveActiveRegionForCurrentMamsUser() { return $this->regions->resolveActiveRegionForCurrentMamsUser(); }
};
aejSet($module,'authorization_service',new AwardsEventAuthorizationService($module,$eventRegions,$eventMams));
final class cms_mailer {
    public static $messages=[]; private $message=[];
    public function SetSMTPDebug($value) { if ($value!==false) { throw new RuntimeException('Debug must be disabled'); } }
    public function AddAddress($value) { $this->message['recipient']=$value; }
    public function SetSubject($value) { $this->message['subject']=$value; }
    public function SetBody($value) { $this->message['body']=$value; }
    public function IsHTML($value) {}
    public function Send() { self::$messages[]=$this->message; return true; }
}
function as09Dispatch(): void {
    global $scores,$entriesModule,$judges;
    CMSMSExt\XTModule::$dispatch=static function($name,$params) use($scores,$entriesModule,$judges) {
        if ($name==='JudgingEntryContextProviderRequested') {
            $callback=function() use($params) { include dirname(__DIR__,3).'/AwardsEntries/event.AwardsContacts.JudgingEntryContextProviderRequested.php'; }; $callback->call($entriesModule);
        } elseif ($name==='HeadJudgeProviderRequested') { $params['request']->provide($judges->GetHeadJudgeProvider()); }
        else {
            $owner=$name==='ParticipationProviderRequested'?'AwardsJudges':'AwardsEntries';
            $callback=function() use($owner,$name,$params) { include dirname(__DIR__,2).'/event.'.$owner.'.'.$name.'.php'; }; $callback->call($scores);
        }
    };
}
function as09Manager(int $region=3): void {
    global $store,$regionService; $GLOBALS['CMS_ADMIN_PAGE']=true; $_SERVER['SCRIPT_FILENAME']=dirname(__DIR__,4).'/admin/moduleinterface.php'; $store->current=0; $regionService->current=$region;
}
function as09Login(array $judge): void {
    global $store,$regionService; $GLOBALS['CMS_ADMIN_PAGE']=false; $store->current=$judge['mams_user_id']; $regionService->current=0;
}
function as09NewJudge(string $surname='Judge',int $home=3,bool $shared=false): array {
    global $judges,$store,$regionService;
    $GLOBALS['CMS_ADMIN_PAGE']=false; $store->current=17; $regionService->current=$home;
    $store->users[17]=['email'=>'owner@example.test','eligible'=>true,'groups'=>[]];
    $manager=$judges->GetActorResolver()->resolveRegionalOwner();
    $created=$judges->GetAccountService()->create($home,'Test',$surname,'as09-'.bin2hex(random_bytes(5)).'@example.test',bin2hex(random_bytes(16)),$manager);
    $mail=end(cms_mailer::$messages);
    if (!preg_match('/<strong>([A-F0-9]{32})<\/strong>/',$mail['body'] ?? '',$match)) { throw new RuntimeException('Real onboarding did not issue confirmation'); }
    $store->current=0; $regionService->current=0;
    $judges->GetCredentialService()->beginConfirmation($match[1]); $judges->GetCredentialService()->completeConfirmation();
    $actor=$judges->GetActorResolver()->resolveJudge(); $profile=$judges->GetProfileService()->get($created['judge_id'],$actor);
    $judges->GetProfileService()->save($created['judge_id'],$profile['edit_version'],['first_name'=>'Test','last_name'=>$surname,'company_name'=>'Company '.$surname,'biography'=>'<p>Public biography.</p>'],$actor);
    $profile=$judges->GetProfileService()->get($created['judge_id'],$actor);
    $judges->GetProfileService()->savePreferences($profile['edit_version'],'1',$shared?'1':'0',$actor);
    $judges->GetProfileService()->accept('1',$actor);
    $context=$judges->GetJudgeService()->getCurrentJudgeContext();
    ascCheck($context['account_eligible'] && $context['terms_accepted'],'Real account confirmation and agreement service');
    as09Manager(); return $context;
}
function as09Entry(int $event,string $state='Judge-ready'): int {
    $db=cmsms()->GetDb(); $repo=new AwardsEntriesEntryRepository(); $row=$repo->createDraft(44,$event,3,4,gmdate('Y-m-d H:i:s')); $id=(int)$row['entry_id'];
    if ($state!=='Draft') {
        $db->Execute('UPDATE '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE.' SET state=?,submission_count=1,first_submitted_at=?,last_submitted_at=? WHERE entry_id=?',[$state,gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s'),$id]);
        (new AwardsEntriesPaymentRepository())->create((new AwardsEntriesPaymentConfirmation($id,'zero','fixture-'.$id,'fixture:'.$id,0,gmdate('Y-m-d H:i:s')))->toArray()+['recorded_at'=>gmdate('Y-m-d H:i:s')]);
    }
    return $id;
}
function as09Refuse(callable $work,?string $reason=null): Throwable {
    try { $work(); } catch (Throwable $e) {
        ascCheck(method_exists($e,'getReasonCode') && ($reason===null || $e->getReasonCode()===$reason),'Refusal expected '.($reason ?? 'owned reason').', got '.get_class($e).': '.$e->getMessage()); return $e;
    }
    throw new RuntimeException('Expected refusal');
}
function as09PostToken(): array {
    $dom=new DOMDocument(); @$dom->loadHTML(xt_utils::create_csrf_inputs()); $result=[];
    foreach ($dom->getElementsByTagName('input') as $input) { $result[$input->getAttribute('name')]=$input->getAttribute('value'); } return $result;
}
function as09Action(string $action,array $params=[]): array {
    global $scores; http_response_code(200); ob_start(); $scores->DoAction($action,'m1_',$params,23); return [http_response_code(),ob_get_clean()];
}
as09Dispatch();
$contactsModule->SetPreference(AwardsContacts::MAMS_MEMBER_GROUP_ID_PREFERENCE,2);
