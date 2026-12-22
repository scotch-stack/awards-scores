<?php
/** CLI only. Reuse the accepted real-driver Events fixture; never bootstrap site. */
putenv('AEJ_REAL_XT=1');
// Registered before database cleanup: a failed native dependency can leave a
// transaction open on the replacement connection. Release its fixture locks first.
register_shutdown_function(static function() { if (function_exists('cmsms') && isset($GLOBALS['aej_app'])) { try { cmsms()->GetDb()->Execute('ROLLBACK'); } catch (Throwable $ignored) {} } });
require __DIR__.'/judging_database.php';
// The reused fixture prefixes bare FK names. Judges already hashes its full
// prefixed table identity; quote its names to test the actual production names.
final class AjNativeConnection extends AeJudgingConnection {
    private function assertScoresSql(string $sql): void {
        $owned=false;
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) { if (($frame['class'] ?? null)==='AwardsScoresContract') { $owned=true; break; } }
        if (!$owned) { return; }
        preg_match_all('/(?:\b(?:FROM|JOIN|INTO|TABLE|REFERENCES)|^UPDATE)\s+`?([a-z0-9_.]+)/i',$sql,$matches);
        foreach ($matches[1] as $table) {
            if (strpos(strtolower($table),'information_schema.')!==0 && strpos($table,cms_db_prefix().'module_awardsscores_')!==0) { throw new LogicException('Scores attempted foreign SQL in isolated test'); }
        }
    }
    public function GetArray($sql,$params=null) { $this->assertScoresSql($sql); return parent::GetArray($sql,$params); }
    public function Execute($sql,$params=null) {
        $this->assertScoresSql($sql);
        $sql=preg_replace('/ADD CONSTRAINT (aj_[a-f0-9]{24})/','ADD CONSTRAINT `$1`',$sql);
        return parent::Execute($sql,$params);
    }
}
$db=cmsms()->db=new AjNativeConnection($aejSpec); $db->Connect(); $db->Execute('SET NAMES utf8mb4');
$module=new AwardsEvents(); cms_utils::$modules['AwardsEvents']=$module;
$judging=$module->GetJudgingService(); $runner=$module->GetJudgingTransactionService();
spl_autoload_register(static function($class) use($aejProject) {
    if (strpos($class,'CMSMS\\Async\\')===0) {
        $parts=explode('\\',$class); $name=array_pop($parts);
        $path=dirname(__DIR__,4).'/lib/classes/Async/'.(substr($name,-5)==='Trait' ? 'class.' : 'class.').$name.'.php';
        if (is_file($path)) { require_once $path; } return;
    }
    foreach (['class.','interface.','trait.'] as $kind) {
        $path=$aejProject.'/modules/AwardsJudges/lib/'.$kind.$class.'.php';
        if (is_file($path)) { require_once $path; return; }
    }
});
require $aejProject.'/modules/AwardsJudges/AwardsJudges.module.php';
require $aejProject.'/modules/CMSMSExt/lib/core/trait.TSingleton.php';
require $aejProject.'/modules/MAMS/lib/class.api.php';
define('MOD_MAMS','MAMS');
require $aejProject.'/modules/MAMS/lib/class.utils.php';
require $aejProject.'/modules/MAMS/lib/interface.mams_auth_consumer.php';
require $aejProject.'/modules/MAMS/lib/class.mams_pure_consumer.php';
require $aejProject.'/modules/MAMS/lib/class.mams_std_consumer.php';

/** The real MAMS API wraps a disposable in-memory manipulator, in both error modes. */
final class AjMamsStore {
    public $groups=['awardsContacts'=>2,'awardsSponsors'=>3];
    public $users=[]; public $current=0; public $writes=[]; public $fail=false; public $failStep=''; public $afterCreate;
    public function GetGroupID($name) { return $this->groups[$name] ?? 0; }
    public function GetGroupInfo($id) { $name=array_search($id,$this->groups,true); return $name===false ? null : ['groupid'=>$id,'groupname'=>$name]; }
    public function AddGroup($name,$description) {
        if ($this->fail) { return [false,'Synthetic failure']; }
        $id=$this->groups ? max($this->groups)+1 : 1; $this->groups[$name]=$id; $this->writes[]=['AddGroup',$name]; return [true,$id];
    }
    public function LoggedIn() { return $this->current>0; }
    public function LoggedInId() { return $this->current; }
    public function GetMemberGroupsArray($id) { return array_map(static function($gid) { return ['groupid'=>$gid]; },$this->users[$id]['groups'] ?? []); }
    public function GetUserName($id) { return $this->users[$id]['email'] ?? null; }
    public function CanUserLogin($id) { return isset($this->users[$id]) && $this->users[$id]['eligible']; }
    public function GetUserID($email) { foreach ($this->users as $id=>$user) { if (strcasecmp($user['email'],$email)===0) { return $id; } } return 0; }
    public function IsValidUsername($email,$check=true) { return filter_var($email,FILTER_VALIDATE_EMAIL)!==false; }
    public function IsValidPassword($password) { return is_string($password) && strlen($password)>=8; }
    public function AddUser($email,$password,$expires,$nonstd=false,$created=null) {
        if ($this->GetUserID($email)) { return [false,'Duplicate']; }
        if ($this->failStep==='create') { return [false,'Synthetic create failure']; }
        $id=max(array_merge([100],array_keys($this->users)))+1;
        $this->users[$id]=['email'=>$email,'groups'=>[],'eligible'=>true,'password_hash'=>password_hash($password,PASSWORD_DEFAULT)];
        $this->writes[]=['AddUser',$id];
        if ($this->afterCreate) { ($this->afterCreate)($id); }
        return [true,$id];
    }
    public function SetUserGroups($id,$groups) {
        if ($this->failStep==='group') { return [false,'Synthetic group failure']; }
        $this->users[$id]['groups']=$groups; return [true,''];
    }
    public function SetUserDisabled($id,$disabled=true) { $this->users[$id]['eligible']=!$disabled; if ($disabled && $this->current===$id) { $this->current=0; } }
    public function UserExistsByID($id) { return isset($this->users[$id]); }
    public function RemoveUserTempCode($id) { return true; }
    public function DeleteUserFull($id) { if ($this->failStep==='delete') { return [false,'Synthetic deletion failure']; } unset($this->users[$id]); return [true,'']; }
    public function SetUserPassword($id,$password) { if ($this->failStep==='password') { return [false,'Synthetic password failure']; } $this->users[$id]['password_hash']=password_hash($password,PASSWORD_DEFAULT); return [true,'']; }
    public function ForcePasswordChange($id,$flag=true) { return true; }
    public function CheckPassword($email,$password,$groups='') { $id=$this->GetUserID($email); return $id && password_verify($password,$this->users[$id]['password_hash'] ?? '') ? $id : 0; }
    public function Login($email,$password,$group='',$ignored=false,$force=false) {
        $id=$this->CheckPassword($email,$password,$group);
        if (!$id || !$this->CanUserLogin($id)) { return [false,'Login failed']; } $this->current=$id; return [$id];
    }
    public function LogoutUser($id,$reason='') { if ($this->current===$id) { $this->current=0; } return true; }
    public function Logout($id='',$reason='') { $this->current=0; return true; }
}
final class AjMamsApi extends \MAMS\api {
    private $store;
    public function __construct($store) { $this->store=$store; }
    public function GetManipulator() { return $this->store; }
}
$store=new AjMamsStore(); $api=new AjMamsApi($store);
cms_utils::$modules['MAMS']=new class($api) {
    private $api; public $version='1.2.2';
    public function __construct($api) { $this->api=$api; }
    public function GetVersion() { return $this->version; }
    public function get_api() { return $this->api; }
    public function GetPreference($key,$default='') { return $key==='max_usernamelength' ? 254 : $default; }
};
cms_utils::$modules['CMSMSExt']=new class { public function GetVersion() { return '1.5.4'; } };
cms_utils::$modules['CmsJobManager']=new class {
    public $jobs=[]; public function GetVersion() { return '1.0.0'; }
    public function delete_jobs_by_module($module) { unset($this->jobs[$module]); }
    public function save_job($job) { $this->jobs[$job->module]=$job; return 1; }
};
final class ModuleOperations {
    public static function get_instance() { return new self(); }
    public function get_module_instance($name) { return cms_utils::get_module($name); }
}
$regionService=new class {
    public $current=3;
    public function getActiveRegionById($id) { return in_array($id,[3,4,5],true) ? ['region_id'=>$id,'alias'=>$id===5 ? 'national' : 'region'.$id] : null; }
    public function resolveActiveRegionForCurrentMamsUser() { return $this->current ? ['region_id'=>$this->current] : null; }
    public function listActiveRegions() { return array_map(static function($id) { return ['region_id'=>$id,'display_name'=>'Region '.$id,'alias'=>$id===5 ? 'national' : 'region'.$id]; },[3,4,5]); }
    public function resolvePostcode($postcode) { return null; }
    public function getNotificationRecipientEmail($regionId) { return 'owner'.$regionId.'@example.test'; }
};
cms_utils::$modules['Regions']=new class($regionService) {
    private $service;
    public function __construct($service) { $this->service=$service; }
    public function GetVersion() { return '0.10.4'; }
    public function GetRegionService() { return $this->service; }
};
$judges=new AwardsJudges(); cms_utils::$modules['AwardsJudges']=$judges;
$assets=getenv('ASC_FIXTURE_ASSETS') ?: sys_get_temp_dir().'/aj-foundation-'.bin2hex(random_bytes(6));
if (!getenv('ASC_FIXTURE_ASSETS')) { mkdir($assets); }
cmsms()->config['uploads_path']=$assets; cmsms()->config['assets_path']=$assets;
register_shutdown_function(static function() use($assets) {
    if (getenv('ASC_FIXTURE_ASSETS')) { return; }
    // Test-created paths only, validated resolved root and no traversal of links.
    if (!preg_match('/^aj-foundation-[a-f0-9]{12}$/D',basename($assets)) || realpath(dirname($assets))!==realpath(sys_get_temp_dir()) || !is_dir($assets)) { return; }
    $walk=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($assets,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($walk as $item) { if ($item->isLink() || $item->isFile()) { unlink($item->getPathname()); } else { rmdir($item->getPathname()); } }
    rmdir($assets);
});
function ajCheck($ok,$message) { aejCheck($ok,$message); }
function ajRefuse(callable $work,string $reason='denied') {
    try { $work(); } catch (Throwable $e) {
        ajCheck(method_exists($e,'getReasonCode') && $e->getReasonCode()===$reason,'Expected '.$reason.', got '.get_class($e).': '.$e->getMessage()); return $e;
    }
    throw new RuntimeException('Expected refusal: '.$reason);
}
function ajCreateJudge(int $mams=21,int $home=3): int {
    global $store;
    $email='judge'.$mams.'@example.test';
    AwardsJudgesContract::execute(cmsms()->GetDb(),'INSERT INTO '.AwardsJudgesContract::table('judges').
        ' (mams_user_id,canonical_email,home_region_id,display_name,surname,company_name,created_at,modified_at) VALUES (?,?,?,?,?,?,?,?)',
        [$mams,$email,$home,'Judge '.$mams,'Surname '.$mams,'Company','2026-12-10 10:00:00','2026-12-10 10:00:00']);
    $id=(int)cmsms()->GetDb()->Insert_ID();
    $store->users[$mams]=['email'=>$email,'groups'=>[$store->groups['awardsJudges']],'eligible'=>true];
    return $id;
}
function ajAccept(int $judgeId): void {
    $db=cmsms()->GetDb(); $text='Synthetic fixture terms; never installed acceptance.'; $hash=hash('sha256',$text);
    $rows=AwardsJudgesContract::rows($db,'SELECT document_id FROM '.AwardsJudgesContract::table('terms_documents'));
    if (!$rows) {
        AwardsJudgesContract::execute($db,'INSERT INTO '.AwardsJudgesContract::table('terms_documents').' (document_key,version,document_text,document_hash,created_at) VALUES (?,?,?,?,?)',
            ['fixture','1',$text,$hash,'2026-12-10 10:00:00']);
        $document=(int)$db->Insert_ID();
    } else { $document=(int)$rows[0]['document_id']; }
    AwardsJudgesContract::execute($db,'INSERT INTO '.AwardsJudgesContract::table('acceptances').' VALUES (?,?,?,?)',[$judgeId,$document,$hash,'2026-12-10 10:00:00']);
    AwardsJudgesContract::execute($db,'INSERT INTO '.AwardsJudgesContract::table('agreements').' VALUES (?,?)',[$judgeId,'2026-12-10 10:00:00']);
}
function ajPrepare(): void {
    global $judges;
    AwardsJudgesSchema::ensure(cmsms()->GetDb());
    $judges->GetSettingsService()->initialize(); $judges->GetAssetStorage()->initialize();
}
