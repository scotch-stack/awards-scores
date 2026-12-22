<?php
/** Actual normal default/portal routes, real owner discovery, Smarty/DM and isolated actors. */
require __DIR__.'/support/stage09.php';
$head=as09NewJudge('Head discovery',4,true); $ordinary=as09NewJudge('Ordinary');
$one=ascEvent(); $two=ascEvent(); $closed=ascEvent(); $foreign=ascEvent();
$eventsTable=cms_db_prefix().AwardsEvents::EVENTS_TABLE;
$db->Execute('UPDATE '.$eventsTable.' SET region_id=4,title=? WHERE event_id=?',['Second Region <Event>',$two]);
$owner=$module->GetJudgingService(); $admin=AwardsEventActor::admin(7);
foreach ([$one,$two,$closed] as $event) { $owner->appointHeadJudge($event,$head['judge_id'],$admin); }
$owner->appointHeadJudge($foreign,$ordinary['judge_id'],$admin);
$db->Execute('UPDATE '.$eventsTable." SET status='closed' WHERE event_id=?",[$closed]);
as09Login($head); $_SERVER['REQUEST_METHOD']='GET';
$assignments=$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('assignments'));
[$status,$html]=as09Action('default');
$dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom);
ascCheck($status===200 && $xp->query('//section//a')->length===2,'Bare shared default page discovers two Head Events with no invitations');
ascCheck(strpos($html,'Second Region &lt;Event&gt;')!==false && strpos($html,'Region #3')!==false && strpos($html,'Region #4')!==false,'Escaped Event/Region labels distinguish cross-Region appointments');
$ids=[];
foreach ($xp->query('//section//a') as $link) { parse_str(parse_url($link->getAttribute('href'),PHP_URL_QUERY),$query); $ids[]=(int)$query['event_id']; }
ascCheck($ids===[$one,$two],'Generated links carry exact owner-discovered Event IDs');
[$status,$forged]=as09Action('default',['event_id'=>$foreign,'judge_id'=>$ordinary['judge_id']]);
ascCheck($status===200 && substr_count($forged,'Open Head Judge oversight')===2 && strpos($forged,'Second Region &lt;Event&gt;')!==false,'Browser Event/judge parameters cannot select another identity or replace automatic discovery');
ascCheck(strpos($html,'No category invitations.')!==false && $db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('assignments'))===$assignments,'Discovery never invents or accepts category assignments');
ascCheck((int)$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('categories'))===0,'Viewing portal does not bind categories');
[$status,$html]=as09Action('head',['event_id'=>$one]);
ascCheck($status===200 && strpos($html,'Head Judge oversight')!==false,'Discovered Head destination opens without category acceptance');
[$status,$html]=as09Action('category',['event_id'=>$one,'category_id'=>4]);
ascCheck($status===200 && strpos($html,'Declare conflict of interest')===false,'Head inspects unassigned category without a conflict form');
ascCheck(as09Action('head',['event_id'=>$foreign])[0]===403,'Other Head Event URL denied');
$db->Execute('UPDATE '.$eventsTable.' SET applications_close_at=?,judging_deadline_at=? WHERE event_id=?',['2099-01-01 00:00:00','2099-02-01 00:00:00',$one]);
[$status,$early]=as09Action('head',['event_id'=>$one]);
ascCheck($status===200 && strpos($early,$scores->Lang('entries_wait'))!==false && as09Action('category',['event_id'=>$one,'category_id'=>4])[0]===403,'Discovered Head appointment cannot bypass entry closing date');
$db->Execute('UPDATE '.$eventsTable.' SET applications_close_at=?,judging_deadline_at=? WHERE event_id=?',['2026-06-01 17:00:00','2026-06-29 17:00:00',$one]);

as09Manager(); $owner->appointHeadJudge($two,null,$admin); as09Login($head);
ascCheck(as09Action('head',['event_id'=>$two])[0]===403,'Saved Head link denied after appointment cleared');
[$status,$html]=as09Action('default'); $dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom);
ascCheck($status===200 && $xp->query('//section//a')->length===1 && strpos($html,'Second Region')===false,'Normal portal immediately drops cleared appointment');
as09Login($ordinary); [$status,$html]=as09Action('default'); $dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom);
ascCheck($status===200 && $xp->query('//section//a')->length===1,'Different Head sees own current appointment only');
ascCheck(as09Action('head',['event_id'=>$one])[0]===403,'Judge cannot use another Head destination');

as09Manager(); $plain=as09NewJudge('No Head'); as09Login($plain);
[$status,$html]=as09Action('default');
ascCheck($status===200 && strpos($html,'Open Head Judge oversight')===false,'Ordinary judge receives no Head navigation');
as09Login($head); $db->Execute('DELETE FROM '.AwardsJudgesContract::table('agreements').' WHERE judge_id=?',[$head['judge_id']]);
[$status,$html]=as09Action('default');
ascCheck($status===200 && strpos($html,'Open Head Judge oversight')===false && strpos($html,$scores->Lang('terms_needed'))!==false,'Agreement required before Head links appear');
$judges->GetProfileService()->accept('1',$judges->GetActorResolver()->resolveJudge());

// Revalidate discovery facts, rather than displaying a stale appointment.
$changed=false;
$db->fault=function($sql) use(&$changed,$db,$eventsTable,$one) {
    if (!$changed && strpos($sql,'SELECT * FROM '.$eventsTable.' WHERE event_id=?')!==false) {
        $changed=true; $db->Execute('UPDATE '.$eventsTable.' SET head_judge_id=NULL WHERE event_id=?',[$one]);
    }
    return false;
};
try { [$status,$html]=as09Action('default'); ascCheck($status===200 && strpos($html,'Open Head Judge oversight')===false,'Appointment changed during discovery cannot leave a displayed grant'); }
finally { $db->fault=null; }
ascCheck($changed,'Live appointment-change injection executed');
as09Manager(); $owner->appointHeadJudge($one,$head['judge_id'],$admin);
$invitation=$scores->GetInvitationService()->inviteJudge($one,4,$head['judge_id'],bin2hex(random_bytes(16)));
as09Login($head); $scores->GetInvitationService()->acceptInvitation($invitation['assignment_id'],bin2hex(random_bytes(16)));
$scores->GetInvitationService()->declareConflict($invitation['assignment_id'],'Known entrant',bin2hex(random_bytes(16)));
as09Entry($one);
[$status,$html]=as09Action('default');
ascCheck($status===200 && str_contains($html,'Open Head Judge oversight') &&
    str_contains($html,'Status: conflicted'),'Head oversight remains available while the judging assignment still shows its conflict');
[$status,$html]=as09Action('category',['event_id'=>$one,'category_id'=>4]);
ascCheck($status===200 && str_contains($html,'View entry') && !str_contains($html,'Score this entry') &&
    !str_contains($html,'Declare conflict of interest'),'Current Head reads the conflicted category without a scoring or conflict action');

// Normal preserving upgrade of the actually installed prior stock wrapper.
$template=$scores->GetTemplateService()->load('','portal');
$template->set_content(file_get_contents(__DIR__.'/fixtures/head_discovery/portal_024.tpl')); $template->save();
$settings=$scores->GetSettingsService()->getSettings(); $before=$db->GetArray('SELECT * FROM '.AwardsScoresContract::table('assignments'));
as09Manager(); $lifecycle->run('upgrade'); $lifecycle->run('upgrade');
ascCheck($scores->GetTemplateService()->load('','portal')->get_content()===trim(file_get_contents(dirname(__DIR__).'/templates/portal.tpl')),'Exact 0.2.4 portal adopts automatic Head navigation');
ascCheck($scores->GetSettingsService()->getSettings()===$settings && $db->GetArray('SELECT * FROM '.AwardsScoresContract::table('assignments'))===$before,'Repeated upgrade preserves settings and assignments');
$template=$scores->GetTemplateService()->load('','portal'); $template->set_content('Custom Head navigation wrapper'); $template->save();
$lifecycle->run('upgrade');
ascCheck($scores->GetTemplateService()->load('','portal')->get_content()==='Custom Head navigation wrapper','Custom wrapper preserved');
echo 'Scores automatic Head navigation: '.$GLOBALS['aej_checks']." checks passed.\n";
