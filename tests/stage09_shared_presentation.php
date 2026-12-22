<?php
/** Actual owner reads, CMSMS Smarty resource/DM, disposable database and actors. */
require __DIR__.'/support/stage09.php';
$judge=as09NewJudge('Shared presentation'); $event=ascEvent(); $entry=as09Entry($event);
$db->Execute('INSERT INTO '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE.' VALUES (44,?,?)',['Hannah <Awards>','active']);
$db->Execute('INSERT INTO '.cms_db_prefix().AwardsContacts::BUSINESS_PROFILES_TABLE.' (contact_id,business_name,job_title,business_setup,staff_count,town_city,postcode,phone,website_url,trading_region_id) VALUES (44,?,?,?,?,?,?,?,?,?)',
    ['Coastline & Coffee','Founder','limited_company',0,'Whitley Bay','NE25 9ZZ','01234','https://example.test',3]);
(new AwardsEntriesAnswerRepository())->saveCurrent($entry,$event,4,'core',0,100,"Private <script>alert(1)</script>\nSecond line",gmdate('Y-m-d H:i:s'));
$inv=$scores->GetInvitationService(); $assignment=$inv->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16)));
as09Login($judge); $inv->acceptInvitation($assignment['assignment_id'],bin2hex(random_bytes(16)));
$view=$entriesModule->GetReadOnlyPresentationService();
$read=fn($work)=>$scores->GetJudgingService()->duringReadyOperation($work);
$category=$read(fn()=>$view->getJudgingCategory($event,4));
ascCheck($category['contract_version']===1 && $category['entries'][0]['entrant_name']==='Hannah <Awards>','Presentation v1 includes bounded current entrant identity');
$old=$read(fn()=>$entriesModule->GetJudgingService()->listCategoryEntries($event,4));
ascCheck(array_keys($old['entries'][0])===['entry_id','entry_reference','business_name','content_revision'],'Existing C03 list shape retained');
[$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4,'category_header_actions'=>'<script>forged-header</script>']);
$dom=new DOMDocument(); @$dom->loadHTML($html); $xpath=new DOMXPath($dom);
ascCheck($status===200 && $xpath->query('//table/thead/tr/th')->length===4,'Assigned category includes a scoring status column');
ascCheck(strpos($html,'forged-header')===false && $xpath->query('//header//form[@action="conflict"]')->length===1,'Browser input cannot inject trusted header HTML or replace Scores-owned form');
ascCheck(strpos($html,'Hannah &lt;Awards&gt;')!==false && strpos($html,'Coastline &amp; Coffee')!==false,'Entrant and business safely escaped');
ascCheck(strpos($html,'Score this entry')!==false && strpos($html,'View entry')===false && strpos($html,'Review claim')===false,'Editable list links directly to the owned scoring action');
$detail=$read(fn()=>$view->getJudgingEntry($entry));
ascCheck($detail['profile']['display_name']==='Hannah <Awards>' && $detail['profile']['business_name']==='Coastline & Coffee','Entries owns profile projection');
$rows=array_column($detail['profile']['rows'],null,'name');
ascCheck($rows['business_setup']['value']==='Limited company' && $rows['staff_count']['value']==='0','Option humanisation and zero staff retained');
ascCheck(!isset($rows['trading_region_id']) && !isset($detail['contact_id']) && !isset($detail['payment']),'No internal Region selector, raw Contact anchor or payment data');
ascCheck($detail['answers'][0]['maximum']===17 && $detail['answers'][0]['wording']==='Retained','Exact maxima and plain-text question guidance');
[$status,$html]=as09Action('entry',['entry_id'=>$entry]);
ascCheck($status===200 && strpos($html,'Entry from Hannah &lt;Awards&gt;')!==false,'Actual Scores entry action includes Entries header');
ascCheck(strpos($html,'Maximum points: 17')!==false && strpos($html,'Limited company')!==false && strpos($html,'Job title')!==false,'Shared detail labels/values/maxima rendered');
ascCheck(strpos($html,'<script>alert')===false && strpos($html,'&lt;script&gt;alert(1)&lt;/script&gt;')!==false,'Stored answers remain escaped text with line breaks');
ascCheck(strpos($html,'/modules/AwardsEntries/css/frontend.css')!==false && strpos($html,'Review claim')===false,'Entries styles included without regional actions');
$formatter=new AwardsEntriesReadOnlyPresenter();
ascCheck($formatter->plainText('<p>Read &amp; check</p><ul><li>One</li><li>Two</li></ul>')==='Read & check One Two','HTML guidance becomes readable safe text');
$fallback=(new AwardsEntriesProfilePresenter())->additionalRows([['name'=>'job_title','type'=>'text'],['name'=>'staff_count','type'=>'number']],['job_title'=>'Director','staff_count'=>0]);
ascCheck(array_column($fallback,'label')===['Job Title','Staff Count'],'Absent definition labels have readable fallbacks');
$db->Execute('UPDATE '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE." SET privacy_state='anonymised' WHERE contact_id=44");
[$status,$html]=as09Action('entry',['entry_id'=>$entry]);
ascCheck($status===200 && strpos($html,'Current profile is unavailable or anonymised.')!==false && strpos($html,'Hannah')===false && strpos($html,'Coastline')===false,'Anonymisation immediately suppresses presentation identity');
$db->Execute('UPDATE '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE." SET privacy_state='active' WHERE contact_id=44");

// Exercise normal upgrade dispatch against genuine DM defaults, never installed rows.
$entriesModule->GetTemplateService()->ensureTypesAndDefaults();
$stockFiles=[AwardsEntries::FRANCHISEE_QUEUE_TEMPLATE_TYPE=>'orig_franchisee_review_queue.tpl',AwardsEntries::FRANCHISEE_DETAIL_TEMPLATE_TYPE=>'orig_franchisee_review_detail.tpl'];
foreach ($stockFiles as $type=>$file) {
    $template=$entriesModule->GetTemplateService()->load($type); $template->set_content(file_get_contents(dirname(__DIR__,2).'/AwardsEntries/tests/fixtures/shared_presentation/'.$file)); $template->save();
}
$upgrade=function() { $oldversion='0.24.1'; $newversion='0.24.2'; include dirname(__DIR__,2).'/AwardsEntries/method.upgrade.php'; };
$before=$db->GetArray('SELECT * FROM '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE);
$named=[];
foreach (['AwardsEntries::'.AwardsEntries::FRANCHISEE_DETAIL_TEMPLATE_TYPE,'AwardsScores::entry'] as $typeName) {
    $type=CmsLayoutTemplateType::load($typeName); $copy=new CmsLayoutTemplate();
    $copy->set_name(CmsLayoutTemplate::generate_unique_name('Named presentation '.$type->get_name()));
    $copy->set_owner(7); $copy->set_type($type); $copy->set_content('Named customised wrapper'); $copy->save();
    $named[]=$copy->get_name();
}
$upgrade->call($entriesModule); $upgrade->call($entriesModule);
foreach ($stockFiles as $type=>$file) {
    ascCheck($entriesModule->GetTemplateService()->load($type)->get_content()===trim(file_get_contents(dirname(__DIR__,2).'/AwardsEntries/templates/'.$file)),'Normal Entries upgrade adopts shared stock '.$type);
}
$custom=$entriesModule->GetTemplateService()->load(AwardsEntries::FRANCHISEE_DETAIL_TEMPLATE_TYPE); $custom->set_content('Custom regional template'); $custom->save();
$upgrade->call($entriesModule);
ascCheck($entriesModule->GetTemplateService()->load(AwardsEntries::FRANCHISEE_DETAIL_TEMPLATE_TYPE)->get_content()==='Custom regional template','Custom regional default preserved');
$template=$scores->GetTemplateService()->load('','portal');
$template->set_content(file_get_contents(__DIR__.'/fixtures/conflict_header/portal_023.tpl')); $template->save();
$lifecycle->run('upgrade'); $lifecycle->run('upgrade');
ascCheck($scores->GetTemplateService()->load('','portal')->get_content()===trim(file_get_contents(dirname(__DIR__).'/templates/portal.tpl')),'Exact 0.2.3 portal migrates to category-header action composition');
foreach (['portal','entry'] as $kind) {
    $template=$scores->GetTemplateService()->load('',$kind); $template->set_content(file_get_contents(__DIR__.'/fixtures/shared_presentation/'.$kind.'.tpl')); $template->save();
}
$lifecycle->run('upgrade'); $lifecycle->run('upgrade');
foreach (['portal','entry'] as $kind) {
    ascCheck($scores->GetTemplateService()->load('',$kind)->get_content()===trim(file_get_contents(dirname(__DIR__).'/templates/'.$kind.'.tpl')),'Scores stock wrapper upgrade '.$kind);
    $template=$scores->GetTemplateService()->load('',$kind); $template->set_content('Custom '.$kind); $template->save();
}
$lifecycle->run('upgrade');
foreach (['portal','entry'] as $kind) { ascCheck($scores->GetTemplateService()->load('',$kind)->get_content()==='Custom '.$kind,'Custom Scores wrapper preserved '.$kind); }
ascCheck($db->GetArray('SELECT * FROM '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE)===$before,'Repeated presentation upgrades preserve populated entries');
foreach ($named as $name) { ascCheck(CmsLayoutTemplate::load($name)->get_content()==='Named customised wrapper','Named copy preserved '.$name); }
// Restore wrappers and prove that changing presentation never grants access.
foreach (['portal','entry'] as $kind) { $template=$scores->GetTemplateService()->load('',$kind); $template->set_content(file_get_contents(dirname(__DIR__).'/templates/'.$kind.'.tpl')); $template->save(); }
$inv->declareConflict($assignment['assignment_id'],'Known entrant',bin2hex(random_bytes(16)));
foreach ([['category',['event_id'=>$event,'category_id'=>4]],['entry',['entry_id'=>$entry]]] as [$action,$params]) {
    [$status,$html]=as09Action($action,$params);
    ascCheck($status===403 && strpos($html,'Hannah')===false && strpos($html,'Coastline')===false && strpos($html,'Private')===false,'Saved '.$action.' route denied after conflict');
}
echo 'Stage 09 shared presentation/upgrade/privacy: '.$GLOBALS['aej_checks']." checks passed.\n";
