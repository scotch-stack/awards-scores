<?php
/** Real CMSMS Design Manager and permission/group storage APIs, disposable prefix. */
define('CMS_DB_PREFIX',cms_db_prefix());
foreach (['class.CmsException.php','class.HookManager.php','class.CmsAdminUtils.php','class.CmsDbQueryBase.php',
    'class.CmsLayoutTemplateQuery.php','class.CmsLayoutCollection.php','class.CmsLayoutTemplateType.php','class.CmsLayoutTemplate.php',
    'class.CmsPermission.php','class.groupoperations.inc.php','class.CMSModule.php','internal/class.CmsTemplateCache.php'] as $file) {
    require_once $aejProject.'/lib/classes/'.$file;
}
final class cms_config { public static function get_instance() { return cmsms()->GetConfig(); } }
final class Events { public static function SendEvent(...$args) {} }
function cms_to_bool($value) { return (bool)$value; }
function endswith($text,$suffix) { return substr($text,-strlen($suffix))===$suffix; }
function munge_string_to_url($text) { return preg_replace('/[^a-z0-9]+/','-',strtolower($text)); }
function cms_mapi_remove_permission($name) {}
$coreTables=[
    'layout_tpl_type'=>'id INT AUTO_INCREMENT PRIMARY KEY, originator VARCHAR(255), name VARCHAR(255), has_dflt INT, one_only INT,
        dflt_contents MEDIUMTEXT, description TEXT, lang_cb TEXT, help_content_cb TEXT, dflt_content_cb TEXT,
        requires_contentblocks INT, owner INT, created INT, modified INT',
    'layout_templates'=>'id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), content MEDIUMTEXT, description TEXT, type_id INT,
        type_dflt INT, category_id INT, owner_id INT, listable INT, created INT, modified INT',
    'layout_tpl_addusers'=>'tpl_id INT,user_id INT',
    'layout_templates_designs'=>'tpl_id INT,design_id INT',
    'permissions'=>'permission_id INT PRIMARY KEY,permission_name VARCHAR(255),permission_text TEXT,permission_source VARCHAR(255),create_date DATETIME,modified_date DATETIME',
    'group_perms'=>'group_perm_id INT PRIMARY KEY,group_id INT,permission_id INT,create_date DATETIME,modified_date DATETIME',
    'groups'=>"group_id INT PRIMARY KEY,group_name VARCHAR(255),group_desc TEXT,active INT",
    'permissions_seq'=>'id INT NOT NULL',
    'group_perms_seq'=>'id INT NOT NULL',
];
// Use actual constants for core table names where they differ.
$coreTables[CmsLayoutCollection::TPLTABLE]='tpl_id INT,design_id INT';
if (!getenv('AEJ_WORKER_PREFIX')) {
foreach ($coreTables as $name=>$ddl) {
    $db->Execute('CREATE TABLE IF NOT EXISTS '.cms_db_prefix().$name.' ('.$ddl.') ENGINE=InnoDB');
}
$db->Execute('INSERT INTO '.cms_db_prefix()."groups VALUES (2,'Admin','Admin',1),(3,'Other','Other',1)");
$db->Execute('INSERT INTO '.cms_db_prefix().'permissions_seq VALUES (0)');
$db->Execute('INSERT INTO '.cms_db_prefix().'group_perms_seq VALUES (0)');
}
$permissionApi=new class extends CMSModule {
    public function __construct() {}
    public function GetName() { return 'AwardsScores'; }
    public function GetVersion() { return '0.1.0'; }
};
/** Framework shell is isolated; actual module services, lifecycle files and native APIs run. */
$lifecycle=new class($scores,$permissionApi) {
    private $scores; private $permissions; public $events=[]; public $handlers=[]; public $plugin=false;
    public function __construct($module,$permissions) { $this->scores=$module; $this->permissions=$permissions; }
    public function __call($name,$args) { return $this->scores->$name(...$args); }
    public function CreatePermission($name,$text) {
        $this->permissions->CreatePermission($name,$text);
        try { CmsPermission::load($name); }
        catch (CmsInvalidDataException $e) {
            // Surface a native error that CMSModule::CreatePermission intentionally swallows.
            $permission=new CmsPermission(); $permission->source='AwardsScores'; $permission->name=$name; $permission->text=$text; $permission->save();
        }
    }
    public function RemovePermission($name) { $this->permissions->RemovePermission($name); }
    public function RemovePreference() { $this->scores->preferences=[]; }
    public function RegisterProviders() {
        foreach ([['AwardsEntries','JudgingAccessProviderRequested'],['AwardsEntries','JudgingParticipantProviderRequested'],['AwardsJudges','ParticipationProviderRequested']] as [$owner,$event]) { $this->AddEventHandler($owner,$event); }
    }
    public function RegisterModulePlugin($forced=true) { $this->plugin=true; }
    public function CreateEvent($name) { $this->events[$name]=true; }
    public function RemoveEvent($name) { unset($this->events[$name]); }
    public function AddEventHandler($owner,$name) { $this->handlers[$owner.':'.$name]=true; }
    public function RemoveEventHandler($owner,$name) { unset($this->handlers[$owner.':'.$name]); }
    public function run(string $file,string $oldversion='0.1.0',string $newversion='0.1.0'): void {
        include dirname(__DIR__,2).'/method.'.$file.'.php';
    }
};
