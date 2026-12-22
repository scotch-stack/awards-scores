<?php
/** Actual XT/CMSModule template-resource behaviour, without installed CMS boot. */
if (PHP_SAPI!=='cli') { exit; }
define('CMS_VERSION','2.2.24'); error_reporting(E_ALL & ~E_DEPRECATED);
$project=dirname(__DIR__,3);
require $project.'/lib/classes/class.CMSModule.php';
require $project.'/modules/CMSMSExt/lib/class.XTModule.php';
require $project.'/lib/smarty/Smarty.class.php';
function cms_join_path(...$parts) { return implode(DIRECTORY_SEPARATOR,$parts); }
function startswith($text,$prefix) { return strpos($text,$prefix)===0; }
define('CMS_ROOT_PATH',$project);
final class cms_config { public static function get_instance() { return ['assets_path'=>sys_get_temp_dir().'/asc-no-template-overrides']; } }
require $project.'/lib/classes/internal/class.CMS_Fixed_Resource_Custom.php';
require $project.'/lib/classes/internal/class.CMSModuleDbTemplateResource.php';

final class AscXTProbe extends CMSMSExt\XTModule {
    public function __construct() {}
    public function GetName() { return 'AwardsScores'; }
    public function Lang() { $key=func_get_arg(0); $lang=[]; require dirname(__DIR__).'/lang/en_US.php'; return $lang[$key] ?? $key; }
    public function prepare($smarty) { $this->set_action_id('cntnt01'); $this->set_action_name('default'); (new ReflectionProperty(CMSModule::class,'_action_tpl'))->setValue($this,$smarty); }
}
$compile=sys_get_temp_dir().'/asc-xt-'.bin2hex(random_bytes(6)); mkdir($compile);
register_shutdown_function(static function() use($compile) {
    if (!preg_match('/^asc-xt-[a-f0-9]{12}$/D',basename($compile)) || realpath(dirname($compile))!==realpath(sys_get_temp_dir())) { return; }
    foreach (new DirectoryIterator($compile) as $file) { if ($file->isFile() && !$file->isLink()) { unlink($file->getPathname()); } } rmdir($compile);
});
final class AscXTResource extends Smarty_Resource_Custom {
    public $requested=[];
    protected function fetch($name,&$source,&$mtime) { $this->requested[]=$name; $source=file_get_contents(dirname(__DIR__).'/templates/foundation_notice.tpl'); $mtime=1; }
}
$smarty=new Smarty(); $smarty->setCompileDir($compile); $resource=new AscXTResource(); $smarty->registerResource('cms_template',$resource);
$smarty->registerResource('module_file_tpl',new CMSModuleFileTemplateResource());
$probe=new AscXTProbe(); $probe->prepare($smarty);
if ($probe->XTGetTemplateResource('cms_template:Selected notice')!=='cms_template:Selected notice') { throw new RuntimeException('XT resource changed'); }
$template=$probe->CreateSmartyTemplate('cms_template:Selected notice'); $template->caching=false; $html=$template->fetch();
if (array_unique($resource->requested)!==['Selected notice'] || strpos($html,'not available yet')===false || strpos($html,'infoCard padWide')===false) { throw new RuntimeException('Native XT notice render failed'); }
$admin=$smarty->createTemplate(dirname(__DIR__).'/templates/defaultadmin.tpl');
foreach (['mod'=>$probe,'actionid'=>'m1_','form_start'=>'<form method="post">','event_form'=>'<form method="get">','csrf'=>'<input name="xt_csrf_name" value="fixture">','form_end'=>'</form>',
    'settings'=>['portal_page_id'=>0,'judges_page_id'=>0],'capabilities'=>['ready'=>false,'reason'=>'dependency_unavailable']] as$key=>$value) { $admin->assign($key,$value); }
$html=$admin->fetch();
if (strpos($html,'dependency_unavailable')===false || substr_count($html,'<form')!==2 || strpos($html,'type="password"')!==false) { throw new RuntimeException('Native admin template render failed'); }
$entry=$smarty->createTemplate(dirname(__DIR__).'/templates/entry.tpl');
$entry->assign('mod',$probe); $entry->assign('entries_assets_url','https://awards.test/modules/AwardsEntries');
$entry->assign('detail',['back_url'=>'https://awards.test/category','presentation'=>[
    'entry_reference'=>'AE-21','category_name'=>'Exact category','event_title'=>'Test Event',
    'profile'=>['available'=>true,'display_name'=>'Person','business_name'=>'Business <script>','location'=>'Town','phone'=>'','website_url'=>'','rows'=>[]],
    'answers'=>[['wording'=>'Question one','guidance'=>'Guidance','maximum'=>17,'display_value'=>'Answer <script>','evidence'=>[['download_url'=>'https://awards.test/?action=judging_evidence&evidence_id=12','original_name'=>'Evidence.docx']]],
        ['wording'=>'Display only','guidance'=>'','maximum'=>0,'display_value'=>'Zero maximum still visible','evidence'=>[]]],'show_maximum'=>true]]);
$html=$entry->fetch();
if (strpos($html,'Maximum points: 17')===false || strpos($html,'Maximum points: 0')===false) { throw new RuntimeException('Exact/zero maxima not rendered'); }
if (strpos($html,'<script>')!==false || strpos($html,'Answer &lt;script&gt;')===false || strpos($html,'Business &lt;script&gt;')===false) { throw new RuntimeException('Private view text escaping failed'); }
if (strpos($html,'&amp;evidence_id=12')===false || strpos($html,'&amp;amp;')!==false || strpos($html,'Evidence.docx')===false) { throw new RuntimeException('Evidence link escaping failed'); }
if (strpos($html,'<form')!==false || strpos($html,'<input')!==false || strpos($html,'<style')!==false || strpos($html,'https://awards.test/modules/AwardsEntries/css/frontend.css')===false) { throw new RuntimeException('Read-only entry template emitted editor/inline styles or omitted owner stylesheet'); }
if (in_array('--preview',$argv,true)) {
    $base='file:///'.str_replace('\\','/',$project);
    $preview=preg_replace('/<link[^>]+stylesheet[^>]+>/', '', $html);
    file_put_contents(sys_get_temp_dir().'/viva-shared-entry-preview.html','<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Shared entry preview</title><link rel="stylesheet" href="'.$base.'/staticSiteDesign/default.css"><link rel="stylesheet" href="'.$base.'/modules/AwardsEntries/css/frontend.css"><link rel="stylesheet" href="'.$base.'/modules/AwardsEntries/css/review.css"></head><body>'.$preview.'</body></html>');
}
$category=$smarty->createTemplate('module_file_tpl:AwardsEntries;read_only_category.tpl');
$category->assign('category',['category_name'=>'Category <unsafe>','event_title'=>'Event & One','entries'=>[]]);
$html=$category->fetch();
if (strpos($html,'headerActions')!==false || strpos($html,'Category &lt;unsafe&gt;')===false) { throw new RuntimeException('Shared header without consumer actions failed'); }
$category->assign('category_header_actions','<button type="button">Trusted consumer action</button>'); $html=$category->fetch();
if (strpos($html,'<div class="headerActions"><button type="button">Trusted consumer action</button></div>')===false) { throw new RuntimeException('Trusted optional header composition failed'); }
echo "Stage 08 native XT / Stage 09 Entry templates: 9 checks passed.\n";
