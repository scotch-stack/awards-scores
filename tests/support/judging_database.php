<?php
/** CLI-only native CMSMS driver; collision-checked disposable tables, no site bootstrap. */
namespace CMSMSExt {
    class XTModule {
        public $allowed = true;
        public $preferences = [];
        public static $dispatch;
        public function CheckPermission($name) { return $this->allowed; }
        public function GetPreference($name, $default = '') { return $this->preferences[$name] ?? $default; }
        public function SetPreference($name, $value) { $this->preferences[$name] = $value; }
        public function SendEvent($name, $params) { if (self::$dispatch) { (self::$dispatch)($name, $params); } }
        public function Audit(...$args) {}
        public function Lang($key, ...$args) {
            $lang = []; require dirname(__DIR__,4) . '/modules/'.$this->GetName().'/lang/en_US.php';
            if (!isset($lang[$key])) { throw new \RuntimeException('Missing language key: '.$key); }
            return $args ? vsprintf($lang[$key], $args) : $lang[$key];
        }
        public function CreateFormStart($id,$action,$returnId,$method='post',$encoding='',$inline=false,$suffix='',$params=[]) {
            $html='<form method="post" action="'.htmlspecialchars($action).'"'.($encoding ? ' enctype="'.htmlspecialchars($encoding).'"' : '').'>';
            foreach ($params as $key=>$value) {
                $html.='<input type="hidden" name="'.$id.$key.'" value="'.htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8').'">';
            }
            return $html;
        }
        public function CreateFormEnd() { return '</form>'; }
        public function CreateLink($id,$action,$returnid='',$contents='',$params=[],$warn='',$onlyhref=false,...$rest) {
            $url='https://awards.test/index.php?'.http_build_query(['action'=>$action,'page'=>$returnid]+$params);
            return htmlspecialchars($url,ENT_QUOTES,'UTF-8');
        }
        public function GetModulePath() { return dirname(__DIR__,4).'/modules/'.$this->GetName(); }
        public function GetModuleURLPath() { return 'https://awards.test/modules/'.$this->GetName(); }
        public function CreateSmartyTemplate($name) {
            $smarty=$GLOBALS['asc_smarty'];
            if (strpos($name,'module_file_tpl:')===0) { return $smarty->createTemplate($name); }
            return substr($name,-4)==='.tpl' ? $smarty->createTemplate(dirname(__DIR__,2).'/templates/'.$name) :
                $smarty->createTemplate('string:'.\CmsLayoutTemplate::load(substr($name,13))->get_content());
        }
        public function CreateEvent($name) { $GLOBALS['aej_registrations'][] = $name; }
        public function AddEventHandler(...$args) {}
        public function RegisterModulePlugin(...$args) {}
        public function set_action_id($id) { $this->_actionid=$id; }
        public function set_action_name($name) { $this->_actionname=$name; }
        public function DoAction($name,$id,$params,$returnid='') {
            // Transport-only dispatch for the real owner action file.
            include dirname(__DIR__,4).'/modules/'.$this->GetName().'/action.'.$name.'.php';
        }
    }
}
namespace {
    if (PHP_SAPI !== 'cli' && !(PHP_SAPI==='cli-server' && getenv('AS09_HTTP_FIXTURE')==='1' && preg_match('/^aej[a-f0-9]{10}_$/D',(string)getenv('AEJ_WORKER_PREFIX')))) { exit; }
    error_reporting(E_ALL & ~E_DEPRECATED);
    define('CMS_VERSION','2.2.24'); define('CMS_ADODB_DT','DT');
    $aejProject = dirname(__DIR__,4);
    spl_autoload_register(static function ($class) use ($aejProject) {
        if (strpos($class,'CMSMS\\Database\\') === 0) {
            $parts = explode('\\',substr($class,strlen('CMSMS\\Database\\'))); $name = array_pop($parts);
            $path = $aejProject.'/lib/classes/Database/'.($parts ? implode('/',$parts).'/' : '').'class.'.$name.'.php';
            if (is_file($path)) { require_once $path; } return;
        }
        foreach (['AwardsEvents','AwardsBlueprint'] as $owner) {
            foreach (['class.','interface.','trait.'] as $kind) {
                $path = $aejProject.'/modules/'.$owner.'/lib/'.$kind.$class.'.php';
                if (is_file($path)) { require_once $path; return; }
            }
        }
    });
    function startswith($text,$prefix) { return strpos($text,$prefix) === 0; }
    function cms_html_entity_decode($text) { return html_entity_decode($text,ENT_QUOTES,'UTF-8'); }
    function cms_join_path(...$parts) { return implode(DIRECTORY_SEPARATOR,$parts); }
    function get_userid($unused = false) { return $GLOBALS['aej_admin_id'] ?? 7; }
    function audit(...$args) {}
    function cms_db_prefix() { return $GLOBALS['aej_prefix']; }
    function cmsms() { return $GLOBALS['aej_app']; }
    function NewDataDictionary($db) { return $db->NewDataDictionary(); }
    final class CmsApp { public static function get_instance() { return cmsms(); } }
    final class ContentOperations {
        public static $pages=[];
        public static function get_instance() { return new self(); }
        public function LoadContentFromId($id) { return self::$pages[$id] ?? ($id===23 ? new \stdClass() : null); }
        public function GetDefaultContent() { return 23; }
    }
    final class AeJudgingApp {
        public $db;
        public $config = [];
        public function GetDb() { return $this->db; }
        public function GetConfig() { return $this->config; }
    }
    final class cms_utils {
        public static $modules = []; public static function get_db() { return cmsms()->GetDb(); }
        public static function get_module($name) { return self::$modules[$name] ?? null; }
        public static function module_available($name) { return isset(self::$modules[$name]); }
    }
    if (!getenv('AEJ_REAL_XT')) {
    final class xt_utils {
        public static function create_csrf_inputs() {
            $name = bin2hex(random_bytes(16)); $token = bin2hex(random_bytes(16));
            $_SESSION['xt_csrf_'.$name] = $token;
            return '<input name="xt_csrf_name" value="'.$name.'"><input name="xt_csrf_token" value="'.$token.'">';
        }
        public static function valid_form_csrf() {
            // Deliberately emulate ignore_xt_csrf: the controller must still
            // demand and consume the real matching session token itself.
            return true;
        }
    }
    } else {
        require_once $aejProject.'/modules/CMSMSExt/lib/class.xt_utils.php';
        require_once $aejProject.'/modules/CMSMSExt/lib/class.xt_param.php';
        require_once $aejProject.'/modules/CMSMSExt/lib/class.config.php';
    }
    $GLOBALS['aej_checks'] = 0;
    function aejCheck($ok, $message) { ++$GLOBALS['aej_checks']; if (!$ok) { throw new \RuntimeException($message); } }
    function aejDeny(callable $work, string $class, string $reason, string $message) {
        try { $work(); }
        catch (\Throwable $e) {
            aejCheck($e instanceof $class, $message.': wrong exception '.get_class($e).' '.$e->getMessage());
            aejCheck($e->getReasonCode() === $reason, $message.': wrong reason');
            return $e;
        }
        throw new \RuntimeException('Expected refusal: '.$message);
    }
    function aejSet($object, string $property, $value): void { (new \ReflectionProperty($object,$property))->setValue($object,$value); }
    $config = (static function ($path) { $config=[]; require $path; return $config; })($aejProject.'/config.php');
    $worker = getenv('AEJ_WORKER_PREFIX');
    if ($worker && (!preg_match('/^aej[a-f0-9]{10}_$/D',$worker) || $worker === ($config['db_prefix'] ?? ''))) {
        throw new \RuntimeException('Invalid fixture worker prefix.');
    }
    $GLOBALS['aej_prefix'] = $worker ?: 'aej'.bin2hex(random_bytes(5)).'_';
    $aejSpec = new \CMSMS\Database\ConnectionSpec();
    $aejSpec->host=$config['db_hostname']; $aejSpec->username=$config['db_username']; $aejSpec->password=$config['db_password'];
    $aejSpec->dbname=$config['db_name']; $aejSpec->port=$config['db_port'] ?? 3306;
    unset($config);
    class AeJudgingConnection extends \CMSMS\Database\mysqli\Connection {
        public $writes = [];
        public $fault;
        public $lostCommit = false;
        public $versionOverride;
        public function GetArray($sql,$params=null) {
            if ($this->fault && ($this->fault)($sql,$params)) { throw new \RuntimeException('Injected isolated read failure.'); }
            if ($sql === 'SELECT VERSION() AS version' && $this->versionOverride !== null) { return [['version'=>$this->versionOverride]]; }
            return parent::GetArray($sql,$params);
        }
        public function Execute($sql,$params=null) {
            // Local FK constraint names must not collide with any installed module.
            $sql = preg_replace('/ADD CONSTRAINT ([a-z][a-z0-9_]+)/','ADD CONSTRAINT '.cms_db_prefix().'$1',$sql);
            if ($this->fault && ($this->fault)($sql,$params)) { throw new \RuntimeException('Injected isolated failure.'); }
            if (preg_match('/^\s*(CREATE TABLE|ALTER TABLE|DROP TABLE|INSERT INTO|UPDATE|DELETE FROM)\s+(?:IF (?:NOT )?EXISTS\s+)?`?([A-Za-z0-9_]+)/i',$sql,$match)) {
                if (strpos($match[2],cms_db_prefix()) !== 0) { throw new \RuntimeException('Fixture write escaped disposable prefix.'); }
                $this->writes[] = $sql;
            }
            return parent::Execute($sql,$params);
        }
        public function CommitTrans($ok=true) {
            $result = parent::CommitTrans($ok);
            if ($this->lostCommit) { $this->lostCommit=false; throw new \RuntimeException('Injected lost commit acknowledgement.'); }
            return $result;
        }
    }
    $GLOBALS['aej_app'] = new AeJudgingApp();
    cmsms()->config = new \ArrayObject(['timezone'=>'Europe/London','admin_path'=>$aejProject.'/admin','ignore_xt_csrf'=>false]);
    $db = cmsms()->db = new AeJudgingConnection($aejSpec);
    aejCheck($db->Connect(),'Native fixture connection'); $db->Execute('SET NAMES utf8mb4');
    if (!$worker) {
        $found=$db->GetOne('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen(cms_db_prefix()),cms_db_prefix()]);
        aejCheck((string)$found === '0','Random prefix collision check');
        register_shutdown_function(static function () use ($db) {
            $db->fault = null; $prefix = cms_db_prefix();
            if (!preg_match('/^aej[a-f0-9]{10}_$/D',$prefix)) { return; }
            // FK disabling is only for this isolated cleanup connection.
            $db->Execute('SET FOREIGN_KEY_CHECKS=0');
            $tables=$db->GetArray('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]);
            foreach ($tables as $row) { $db->Execute('DROP TABLE `'.$row['TABLE_NAME'].'`'); }
            $db->Execute('SET FOREIGN_KEY_CHECKS=1');
        });
    }
    $GLOBALS['CMS_ADMIN_PAGE'] = true; $_SERVER['SCRIPT_FILENAME']=$aejProject.'/admin/moduleinterface.php';
    require_once $aejProject.'/modules/AwardsEvents/AwardsEvents.module.php';
    require_once $aejProject.'/modules/AwardsBlueprint/AwardsBlueprint.module.php';
    require_once $aejProject.'/modules/AwardsEvents/lib/function.schema.php';
    $module = new AwardsEvents();
    cms_utils::$modules['AwardsEvents'] = $module;
    $blueprint = cms_utils::$modules['AwardsBlueprint'] = new AwardsBlueprint();
    $definitions = new class {
        public $pointValue = 99;
        public $missing = false;
        public $optional = [];
        public function resolveEventReferences($categoryIds,$questionIds) {
            $questions=[];
            foreach ($questionIds as $id) {
                if ($this->missing) { continue; }
                $questions[]=['question_id'=>$id,'scope'=>$id===100?'core':'category','wording'=>'Retained <wording>',
                    'help_text'=>'Retained help','field_type'=>$id===100?'textarea':'file','point_value'=>$this->pointValue,
                    'validation'=>['required'=>!in_array($id,$this->optional,true)],'options'=>[],'status'=>'retired','upload_constraints'=>$id===100?null:['max_files'=>2]];
            }
            return ['categories'=>array_map(static function($id) { return ['category_id'=>$id,'display_name'=>'Retained category','status'=>'retired']; },$categoryIds), 'questions'=>$questions];
        }
    };
    aejSet($blueprint,'blueprint_service',$definitions);
    $regions = new class {
        public $current = 3;
        public function resolveActiveRegionForCurrentMamsUser() { return $this->current ? ['region_id'=>$this->current] : null; }
        public function getAdminRegion($id,$active) { return ['region_id'=>$id]; }
    };
    $mams = new AwardsEventsMamsAdapter();
    $mamsApi = new class {
        public $id=17;
        public function LoggedIn() { return $this->id>0; }
        public function LoggedInId() { return $this->id; }
        public function GetGroupList() { return ['Regions'=>2]; }
        public function MemberOfGroup($id,$group) { return true; }
    };
    cms_utils::$modules['MAMS'] = new class($mamsApi) {
        private $api;
        public function __construct($api) { $this->api=$api; }
        public function get_api() { return $this->api; }
    };
    aejSet($mams,'checked',true); aejSet($mams,'mams',$mamsApi);
    aejSet($module,'authorization_service',new AwardsEventAuthorizationService($module,$regions,$mams));
    $judging = $module->GetJudgingService(); $runner = $module->GetJudgingTransactionService();
    if (!$worker) { awardsevents_create_schema(); AwardsEventsResetProtocol::install($db); }
    function aejEvent(int $region = 3): int {
        $db=cmsms()->GetDb();
        $db->Execute('INSERT INTO '.cms_db_prefix().AwardsEvents::EVENTS_TABLE.
            ' (region_id,title,status,applications_open_at,applications_close_at,judging_deadline_at,created_actor_type,created_actor_id,created_target_region_id,created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$region,'Fixture Event','open','2026-01-01 09:00:00','2026-06-01 17:00:00','2026-06-29 17:00:00','admin',7,$region,'2026-01-01 00:00:00']);
        return (int)$db->Insert_ID();
    }
}
