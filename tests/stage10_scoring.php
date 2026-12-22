<?php
require __DIR__.'/support/stage09.php';

$judge = as09NewJudge('Scoring');
$head = as09NewJudge('Head');
$event = ascEvent();
$foreignEvent = ascEvent();
$foreign = as09Entry($foreignEvent);
$foreignCore = $module->GetJudgingService()->getCategoryRecipe($foreignEvent,4)['questions'][0]['reference_id'];
$definitions->optional = [200,201];
$references = cms_db_prefix().AwardsEvents::QUESTION_REFERENCES_TABLE;
foreach ([200=>100,201=>0] as $question=>$points) {
    $db->Execute("INSERT INTO $references (event_id,question_id,scope,category_id,snapshot_points,created_at) VALUES (?,?,'category',4,?,?)",
        [$event,$question,$points,gmdate('Y-m-d H:i:s')]);
}
[$core,$evidence,$zeroPoint] = array_column($module->GetJudgingService()->getCategoryRecipe($event,4)['questions'],'reference_id');
$module->GetJudgingService()->appointHeadJudge($event,$head['judge_id'],AwardsEventActor::admin(7));
$invitation = $scores->GetInvitationService()->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16)));
$foreignInvitation = $scores->GetInvitationService()->inviteJudge($foreignEvent,4,$judge['judge_id'],bin2hex(random_bytes(16)));
$ids = [];
for ($i=0;$i<6;++$i) { $ids[] = as09Entry($event); }
$arrival = as09Entry($event,'In review');
[$first,$second,$third,$fourth,$fifth,$sixth] = $ids;
as09Login($judge);
$card = $scores->GetInvitationService()->acceptInvitation($invitation['assignment_id'],bin2hex(random_bytes(16)))['card_id'];
$scores->GetInvitationService()->acceptInvitation($foreignInvitation['assignment_id'],bin2hex(random_bytes(16)));
$service = $scores->GetScoringService();
$read = static function () use ($service,$card) { return $service->getOwnCard($card); };
$save = static function (array $patch,?string $token=null) use ($service,$card,$read) {
    $view = $read();
    return $service->savePatch($card,$patch,$view['edit_version'],$view['generation'],$token);
};
$mark = static function ($entry,$ref,$value,$revision=1) { return ['entry_id'=>$entry,'question_reference_id'=>$ref,'content_revision'=>$revision,'mark'=>$value]; };
$wow = static function ($entry,$points) { return ['wow'=>['entry_id'=>$entry,'content_revision'=>1,'points'=>$points]]; };
$cmsLifecycle = $lifecycle;
$scores->GetJudgingService()->duringReadyOperation(function () use ($scores,$module,$entriesModule,$judge,$head,$event,$foreign,$foreignCore,
    $core,$evidence,$zeroPoint,$ids,$arrival,$first,$second,$third,$fourth,$sixth,$card,$service,$read,$save,$mark,$wow,$db,$cmsLifecycle) {
    $before = $read();
    [$status,$dashboard] = as09Action('portal');
    ascCheck($status===200 && str_contains($dashboard,'Welcome back') && str_contains($dashboard,'My categories') &&
        str_contains($dashboard,'Unscored: 6') && str_contains($dashboard,'Unscored: 1') &&
        substr_count($dashboard,'Wow points: up to 10 available')===2,'Dashboard shows independent progress for two assigned categories');
    [$status,$category] = as09Action('category',['event_id'=>$event,'category_id'=>4]);
    ascCheck($status===200 && str_contains($category,'Score this entry') && str_contains($category,'action=score_entry') &&
        str_contains($category,'Declare conflict of interest') && !str_contains($category,'Open my scorecard'),'Each entrant links to its editor from the list with the initial conflict control');
    [$status,$profile] = as09Action('portal',['dashboard_tab'=>'profile']);
    ascCheck($status===200 && str_contains($profile,'My profile') && !str_contains($profile,'Unscored: 6'),'Profile tab shows its own panel without category progress');
    foreach ([-1,101,17.5,17.0,'17',true,[]] as $bad) { as09Refuse(fn()=>$save(['marks'=>[$mark($first,$evidence,$bad)]])); }
    as09Refuse(fn()=>$save(['marks'=>[$mark($first,$core,18)]]),'invalid_mark');
    as09Refuse(fn()=>$save(['marks'=>[$mark($first,$zeroPoint,0)]]),'invalid_mark');
    as09Refuse(fn()=>$save(['marks'=>[$mark($first,100,0)]]),'invalid_mark');
    as09Refuse(fn()=>$save(['marks'=>[$mark($first,$foreignCore,0)]]),'invalid_mark');
    as09Refuse(fn()=>$save(['marks'=>[$mark($foreign,$core,0)]]),'denied');
    as09Refuse(fn()=>$save(['marks'=>[$mark($first,$core,0,2)]]),'stale_version');
    as09Refuse(fn()=>$save(['marks'=>[$mark($first,$core,0),$mark($first,$core,1)]]),'invalid_request');
    foreach ([0,11,'1',1.5,true] as $bad) { as09Refuse(fn()=>$save($wow($fourth,$bad)),'invalid_request'); }
    as09Refuse(fn()=>$save(['feedback'=>[['entry_id'=>$first,'text'=>'Too early']]]),'feedback_unavailable');
    ascCheck($read()===$before,'Failed patches write nothing');
    $zero = $save(['marks'=>[$mark($first,$core,0)]]);
    ascCheck($read()['marks'][$first][$core]===0 && $zero['scored_entry_count']===0,'An explicit zero persists and the positive evidence criterion is still required');
    as09Refuse(fn()=>$service->savePatch($card,['marks'=>[$mark($first,$core,1)]],$before['edit_version'],$before['generation']),'stale_version');
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=as09PostToken();
    [$status,$staleForm] = as09Action('save_scores',['card_id'=>$card,'entry_id'=>$first,'edit_version'=>$before['edit_version'],
        'generation'=>$before['generation'],'content_revision'=>1,'marks'=>[$core=>'4'],'intent'=>'score']);
    ascCheck($status===409 && str_contains($staleForm,'card has changed') && str_contains($staleForm,'value="4"') &&
        $read()['marks'][$first][$core]===0,'Stale Save and Return retains input and leaves the saved mark intact');
    $_SERVER['REQUEST_METHOD']='GET';
    ascCheck(as09Action('score_entry',['card_id'=>$card,'entry_id'=>$first])[0]===200,'Judge entry editor renders');
    [$status,$editor] = as09Action('score_entry',['card_id'=>$card,'entry_id'=>$first]);
    ascCheck($status===200 && str_contains($editor,'data-score-mark="'.$core.'"') && str_contains($editor,'data-score-mark="'.$evidence.'"') &&
        !str_contains($editor,'data-score-mark="'.$zeroPoint.'"') && str_contains($editor,'max="100"') && str_contains($editor,'value="0"'),'Editor uses exact criterion maxima and renders explicit zero');
    ascCheck(str_contains($editor,'Back to category') && str_contains($editor,'action=category'),'Editor returns directly to the category');
    $dom = new DOMDocument();
    @$dom->loadHTML($editor);
    $xp = new DOMXPath($dom);
    ascCheck($xp->query('//section[header/h2[text()="My marks"]]')->length===1 &&
        $xp->query('//section[h2[text()="Award Wow Points"]]')->length===1 &&
        str_contains($editor,'Please enter a score in every box') && str_contains($editor,'awarding them here removes the previous award'),
        'The editor places scoring guidance and the separately headed wow card in distinct panels');
    ascCheck($xp->query('//*[@data-score-criterion][contains(@class,"purpleTintBack")][input[@value="0"]]/div/span[@data-score-marked and not(@hidden)]')->length===1 &&
        $xp->evaluate('string(//*[@data-score-total])')==='0' &&
        $xp->query('//*[@data-score-feedback-block][@hidden]')->length===1,
        'The editor highlights saved zero and keeps the feedback panel closed before ranking');
    [$status,$category] = as09Action('category',['event_id'=>$event,'category_id'=>4]);
    ascCheck($status===200 && str_contains($category,'Score this entry') && !str_contains($category,'Open my scorecard') && !str_contains($category,'Declare conflict of interest'),
        'Own live category links to the scorecard and the initial conflict control is absent after scoring');

    $readCategoryScores = static function () use ($event,$card) {
        [$status,$html] = as09Action('category',['event_id'=>$event,'category_id'=>4]);
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xp = new DOMXPath($dom);
        $rows = [];
        foreach ($xp->query('//tr[td[@data-label="Status / Score"]]') as $row) {
            $href = $xp->evaluate('string(td/a/@href)',$row);
            parse_str(parse_url($href,PHP_URL_QUERY) ?? '',$query);
            $cell = $xp->query('td[@data-label="Status / Score"]',$row)->item(0);
            $rows[(int)$query['entry_id']] = [
                'score'=>$xp->evaluate('normalize-space(text()[normalize-space()][1])',$cell),
                'text'=>$cell->textContent,
                'gold'=>$row->getAttribute('class')==='submittedBadge',
                'button'=>$xp->evaluate('normalize-space(td/a)',$row),
                'button_class'=>$xp->evaluate('string(td/a/@class)',$row),
                'opens_editor'=>($query['action'] ?? '')==='score_entry' && (int)($query['card_id'] ?? 0)===$card
            ];
        }
        return [$status,$rows,$html];
    };
    $save(['marks'=>[$mark($first,$evidence,0),$mark($sixth,$core,2)]]);
    $save($wow($sixth,5));
    [$status,$rows] = $readCategoryScores();
    ascCheck($status===200 && count($rows)===6 && $rows[$first]['score']==='0' && !$rows[$first]['gold'] &&
        $rows[$sixth]['score']==='Scoring incomplete' && $rows[$sixth]['gold'] &&
        str_contains($rows[$sixth]['text'],'Wow points recipient (5)'),
        'Completed zero displays as zero and an incomplete wow recipient gets the highlight without a total');
    ascCheck($rows[$first]['button']==='Entry Scored' && str_contains($rows[$first]['button_class'],'draftBadge') &&
        $rows[$first]['opens_editor'] && $rows[$sixth]['button']==='Score this entry' &&
        str_contains($rows[$sixth]['button_class'],'purpleBack') && $rows[$sixth]['opens_editor'],
        'Completed zero gets a muted clickable button before ranking, while an incomplete row still offers scoring');

    $marks = [];
    foreach ([100,100,95,90,90,80] as $index=>$points) {
        $corePoints = $ids[$index]===$sixth ? 2 : 0;
        $marks[] = $mark($ids[$index],$core,$corePoints);
        $marks[] = $mark($ids[$index],$evidence,$points-$corePoints);
    }
    $result = $save(['marks'=>$marks,'wow'=>null]);
    [$status,$waitingCategory] = as09Action('category',['event_id'=>$event,'category_id'=>4]);
    ascCheck($result['scored_entry_count']===6 && !$result['wow_allocated'] && $result['feedback_required_entry_ids']===[] &&
        !$result['complete'] && $status===200 &&
        str_contains($waitingCategory,'Feedback opens once every entry is fully scored and you have awarded wow points to one entrant.') &&
        !str_contains($waitingCategory,'Add Feedback') && !str_contains($waitingCategory,'Top three score'),
        'Complete marks without wow show waiting guidance without feedback or rankings');
    [$status,$waitingEditor] = as09Action('score_entry',['card_id'=>$card,'entry_id'=>$first]);
    $dom = new DOMDocument();
    @$dom->loadHTML($waitingEditor);
    $xp = new DOMXPath($dom);
    ascCheck($status===200 && $xp->query('//*[@data-score-feedback-block and @hidden]/textarea[@disabled]')->length===1,
        'Completed entry hides and disables its feedback editor while no wow is assigned');
    as09Refuse(fn()=>$save(['feedback'=>[['entry_id'=>$first,'text'=>'Still waiting for wow']]]),'feedback_unavailable');
    $result = $save($wow($sixth,5));
    ascCheck($result['feedback_required_entry_ids']===array_slice($ids,0,5) && !$result['complete'],'Ties at 100 and 90 include five at three distinct levels');
    ascCheck($read()['missing_feedback_entry_ids']===array_slice($ids,0,5),'Required feedback is initially missing');
    [$status,$rankedEditor] = as09Action('score_entry',['card_id'=>$card,'entry_id'=>$first]);
    $dom = new DOMDocument('1.0','UTF-8');
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$rankedEditor);
    $xp = new DOMXPath($dom);
    $feedbackPanel = '//form/section[@data-score-feedback-block and not(@hidden)]';
    ascCheck($status===200 && $xp->query($feedbackPanel.'/following-sibling::div[@class="scoreGrid"]')->length===1 &&
        $xp->query($feedbackPanel.'/textarea[@rows="12" and not(@disabled)]')->length===1 &&
        $xp->evaluate('normalize-space('.$feedbackPanel.'/h2)')==='Joint first · 100 points' &&
        $xp->evaluate('string(//*[@data-score-total])')==='100',
        'Ranked entry opens with a full-width editable feedback panel above the grid, joint place and current total');
    [$status,$rows,$category] = $readCategoryScores();
    ascCheck($status===200 && $rows[$first]['score']==='100' && $rows[$sixth]['score']==='85' &&
        $rows[$sixth]['gold'] && str_contains($rows[$sixth]['text'],'Wow points recipient (5)'),
        'The category shows completed marks and adds the wow award to its recipient total');
    ascCheck(count(array_filter($rows,static fn($row) => $row['button']==='Add Feedback' &&
        str_contains($row['button_class'],'purpleBack') && $row['opens_editor']))===6 &&
        substr_count($category,'Top three score')===5 && !str_contains($rows[$sixth]['text'],'Top three score'),
        'All entrants offer Add Feedback and each tied top-three entrant has a rank marker');
    $comments = array_map(static function ($entry) { return ['entry_id'=>$entry,'text'=>'Private draft for '.$entry.' <b>literal</b>']; },array_slice($ids,0,5));
    $save(['feedback'=>[$comments[3]]]);
    [$status,$rows,$category] = $readCategoryScores();
    ascCheck($status===200 && $rows[$fourth]['button']==='Score Added and Feedback Added' &&
        str_contains($rows[$fourth]['button_class'],'draftBadge') && $rows[$fourth]['opens_editor'] &&
        $rows[$first]['button']==='Add Feedback' && $rows[$sixth]['button']==='Add Feedback' &&
        !str_contains($category,'Private draft'),'A saved third-place comment gets a clickable label alongside pending and other scored entries');
    $save(['feedback'=>[['entry_id'=>$fourth,'text'=>' ']]]);
    [$status,$rows] = $readCategoryScores();
    ascCheck($status===200 && $rows[$fourth]['button']==='Add Feedback','Clearing a required comment restores the feedback prompt');
    $result = $save(['feedback'=>$comments]);
    ascCheck($result['complete'] && !str_contains(json_encode($result),'Private draft'),'All required feedback plus wow completes the draft summary without echoing text');
    [$status,$rows] = $readCategoryScores();
    ascCheck($status===200 && $rows[$sixth]['button']==='Add Feedback' &&
        count(array_filter($rows,static fn($row) => $row['button']==='Score Added and Feedback Added' &&
        str_contains($row['button_class'],'draftBadge') && $row['opens_editor']))===5,
        'Required feedback completes the draft while other entrants still offer optional feedback');
    [$status,$optionalEditor] = as09Action('score_entry',['card_id'=>$card,'entry_id'=>$sixth]);
    ascCheck($status===200 && str_contains($optionalEditor,'Score · 85 points') &&
        !str_contains($optionalEditor,'data-score-feedback disabled'),'The lower-ranked entry has an enabled feedback box');
    $save(['feedback'=>[['entry_id'=>$sixth,'text'=>'Private draft outside the top three']]]);
    [$status,$rows] = $readCategoryScores();
    ascCheck($status===200 && $rows[$sixth]['button']==='Score Added and Feedback Added','Optional feedback saves and gets the same completed label');

    $beforeWowRemoval = $read();
    $savedComments = $beforeWowRemoval['feedback'];
    $clearWow = ['card_id'=>$card,'edit_version'=>$beforeWowRemoval['edit_version'],'generation'=>$beforeWowRemoval['generation'],
        'content_revision'=>1,'wow_points'=>'','intent'=>'wow'];
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=as09PostToken();
    [$status] = as09Action('save_scores',$clearWow+['entry_id'=>$first]);
    ascCheck($status===400 && $read()===$beforeWowRemoval,'Submitting a blank wow box on a different entry preserves the award');
    $_POST=as09PostToken();
    [$status,$clearedEditor] = as09Action('save_scores',$clearWow+['entry_id'=>$sixth,'marks'=>[$core=>'2',$evidence=>'78']]);
    $unallocated = $read();
    ascCheck($status===200 && $unallocated['wow']===null && !$unallocated['complete'] && $unallocated['feedback_required_entry_ids']===[] &&
        $unallocated['marks']===$beforeWowRemoval['marks'] && $unallocated['feedback']===$savedComments &&
        str_contains($clearedEditor,'data-awarded-wow="0">80<'),
        'Award Wow Points with a blank recipient field removes the award and pauses feedback while preserving marks and comments');
    $_POST=as09PostToken();
    [$status] = as09Action('save_scores',$clearWow+['entry_id'=>$sixth]);
    ascCheck($status===409 && $read()===$unallocated,'An older blank form cannot overwrite the current version');
    $_SERVER['REQUEST_METHOD']='GET';
    $reopened = $save($wow($sixth,1));
    ascCheck($reopened['complete'] && $reopened['feedback_required_entry_ids']===array_slice($ids,0,5) &&
        $read()['feedback']===$savedComments &&
        $service->getOwnProgress($card)['feedback_added_entry_ids']===$ids,
        'One wow point restores feedback and the saved comments still count');
    $save($wow($sixth,5));

    $beforeClear = $read();
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=as09PostToken();
    [$status] = as09Action('save_scores',['card_id'=>$card,'entry_id'=>$first,'edit_version'=>$beforeClear['edit_version'],
        'generation'=>$beforeClear['generation'],'content_revision'=>1,'marks'=>[$core=>'0',$evidence=>''],
        'feedback'=>$beforeClear['feedback'][$first],'wow_points'=>'','intent'=>'score']);
    $_SERVER['REQUEST_METHOD']='GET';
    $paused = $read();
    ascCheck($status===303 && !isset($paused['marks'][$first][$evidence]) && !$paused['ranked'] && !$paused['complete'] &&
        $paused['feedback_required_entry_ids']===[] && $paused['feedback']===$beforeClear['feedback'] && $paused['wow']===$beforeClear['wow'],
        'Clearing a mark with Save and Return pauses eligibility across the judge card and preserves written feedback');
    [$status,$rows] = $readCategoryScores();
    ascCheck($status===200 && $rows[$first]['button']==='Score this entry' && $rows[$first]['score']==='Scoring incomplete' &&
        count(array_filter($rows,static fn($row) => $row['button']==='Entry Scored'))===5 &&
        $service->getOwnCard($card,$second)['editor_feedback']===null,
        'While paused, feedback actions disappear, other scored rows keep their totals and editor feedback is unavailable');
    $rerank = $save(['marks'=>[$mark($first,$evidence,80)]]);
    ascCheck($rerank['ok'] && !in_array($first,$rerank['feedback_required_entry_ids'],true) &&
        $read()['feedback']===$beforeClear['feedback'],
        'A rank change keeps the comment when an entry drops outside the top three');
    $restored = $save(['marks'=>[$mark($first,$evidence,100)]]);
    ascCheck($restored['complete'] && $read()['feedback']===$beforeClear['feedback'] && $read()['missing_feedback_entry_ids']===[],
        'Restoring the same ranking reuses all written comments with no new feedback due');
    $save(['marks'=>[$mark($third,$evidence,null)]]);
    $save(['marks'=>[$mark($third,$evidence,85)]]);
    [$status,$rows] = $readCategoryScores();
    ascCheck($status===200 && $rows[$third]['button']==='Score Added and Feedback Added' &&
        $rows[$sixth]['button']==='Score Added and Feedback Added' && str_contains($rows[$sixth]['text'],'Top three score') &&
        $read()['feedback']===$beforeClear['feedback'] && $read()['missing_feedback_entry_ids']===[],
        'An optional comment already saved counts when that entry moves into the top three');
    $save(['marks'=>[$mark($third,$evidence,95)]]);
    [$status,$summary] = as09Action('scorecard',['card_id'=>$card]);
    ascCheck($status===200 && str_contains($summary,'6 of 6') && substr_count($summary,'Top three score')===5 &&
        substr_count($summary,'Score Added and Feedback Added')===6 && !str_contains($summary,'Private draft'),
        'Private scorecard shows the top scores and saved feedback actions without comment text');
    [$status,$dashboard] = as09Action('portal');
    ascCheck($status===200 && str_contains($dashboard,'Scored: 6') && str_contains($dashboard,'Unscored: 1') &&
        str_contains($dashboard,'Wow points: 5 awarded') && !str_contains($dashboard,'Private draft'),'Dashboard reflects actual marks and wow for each own category without comment text');
    $base = $read();
    $discardPatch = $wow($first,10);
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=as09PostToken();
    $attempt = ['card_id'=>$card,'entry_id'=>$first,'edit_version'=>$base['edit_version'],'generation'=>$base['generation'],
        'content_revision'=>1,'marks'=>[$core=>'0',$evidence=>'100'],'wow_points'=>'10','intent'=>'wow'];
    [$status] = as09Action('save_scores',$attempt);
    $_SERVER['REQUEST_METHOD']='GET';
    $moved = $read();
    ascCheck($status===200 && $moved['wow']['entry_id']===$first && $moved['feedback']===$base['feedback'],
        'Native wow move saves the new rank and preserves all previously written comments');
    [$status,$wowEditor] = as09Action('score_entry',['card_id'=>$card,'entry_id'=>$first]);
    ascCheck($status===200 && str_contains($wowEditor,'First place · 110 points') &&
        str_contains($wowEditor,'data-awarded-wow="10">110<'),
        'The editor renders existing wow points in both the placement score and the running total');
    [$status,$rows] = $readCategoryScores();
    ascCheck($status===200 && $rows[$first]['score']==='110' && $rows[$first]['gold'] &&
        str_contains($rows[$first]['text'],'Wow points recipient (10)') && $rows[$sixth]['score']==='80' &&
        !$rows[$sixth]['gold'] && !str_contains($rows[$sixth]['text'],'Wow points recipient'),
        'Moving the wow award updates both totals, the recipient label and the row highlight');
    as09Refuse(fn()=>$save($discardPatch,str_repeat('c',64)),'stale_version');

    $gateway = new class($module) {
        private $events;
        public function __construct($events) { $this->events = $events; }
        public function getEntryReadyRecipe($event,$category) {
            $recipe = $this->events->GetJudgingService()->getCategoryRecipe($event,$category);
            return ['event'=>$recipe['event'],'category'=>$recipe['category']+['snapshot_price'=>'0.00']];
        }
    };
    $contacts = new class { public function recordEntryActivity($data) {} };
    $lifecycle = new AwardsEntriesLifecycleService($entriesModule,$entriesModule->GetEntryAuthorizationService(),$gateway,$contacts,
        null,null,null,null,null,null,null,null,$entriesModule->GetTransactionCoordinator());
    $admin = AwardsEntriesActor::centralAdmin(7);
    $beforeAdmission = $read();
    as09Manager();
    $lifecycle->approve($admin,$arrival);
    as09Login($judge);
    $now = $read();
    ascCheck(count($now['entries'])===7 && !isset($now['marks'][$arrival]) && $now['marks']===$beforeAdmission['marks'] &&
        $now['feedback']===$beforeAdmission['feedback'] && !$now['ranked'] && $now['generation']===$beforeAdmission['generation']+1,
        'Ordinary post-close approval adds an unscored Entry and preserves marks and comments');
    ascCheck($service->getOwnCard($card,$first)['editor_feedback']===null,'The placement is temporarily unavailable when a new entry still needs scoring');
    as09Refuse(fn()=>$service->savePatch($card,['marks'=>[$mark($first,$core,1)]],$beforeAdmission['edit_version'],$beforeAdmission['generation']),'stale_version');
    as09Manager();
    $sourceChallenge = $lifecycle->returnForChanges($admin,$first,'other','Please revise','Judge-ready');
    ascCheck($sourceChallenge['code']==='feedback_confirmation_required' && $sourceChallenge['discard_count']===1 &&
        !str_contains(json_encode($sourceChallenge),'Private draft') && !isset($sourceChallenge['card_id']),'Owner source change returns only a private discard count and confirmation data');
    $retry = array_intersect_key($sourceChallenge,['operation_id'=>1,'discard_token'=>1]);
    $return = static function (array $confirmation) use ($lifecycle,$first) {
        return $lifecycle->returnForChanges(AwardsEntriesActor::centralAdmin(get_userid(false)),$first,'other','Please revise','Judge-ready',$confirmation);
    };
    $GLOBALS['aej_admin_id'] = 8;
    as09Refuse(fn()=>$return($retry),'stale_version');
    $GLOBALS['aej_admin_id'] = 7;
    as09Login($judge);
    ascCheck($read()===$now,'Source warning and wrong-actor retry leave the draft and roster unchanged');
    as09Manager();
    $db->fault = static fn($sql)=>str_starts_with($sql,'INSERT INTO '.cms_db_prefix().AwardsEntries::TRANSITION_HISTORY_TABLE);
    $rolledBack = false;
    try { $return($retry); } catch (RuntimeException $e) { $rolledBack = true; }
    $db->fault = null;
    as09Login($judge);
    ascCheck($rolledBack && $read()===$now,'Source failure rolls back marks, wow, feedback and challenge consumption');
    as09Manager();
    $return($retry);
    as09Login($judge);
    $after = $read();
    ascCheck(!isset($after['entries'][$first]) && !isset($after['marks'][$first]) && !isset($after['feedback'][$first]) && $after['wow']===null &&
        $after['marks'][$second]===$now['marks'][$second] && $after['generation']===$now['generation']+1 &&
        $after['feedback']===array_diff_key($now['feedback'],[$first=>true]),'Confirmed removal clears only the revised entry’s work');
    as09Refuse(fn()=>$save(['marks'=>[$mark($first,$core,0)]]),'denied');

    as09Login($head);
    as09Refuse(fn()=>$read(),'denied');
    as09Refuse(fn()=>$service->getOwnProgress($card),'denied');
    as09Refuse(fn()=>$entriesModule->GetJudgingService()->authorizeEntryAccess($second,'mark'),'denied');
    [$status,$overview] = as09Action('category',['event_id'=>$event,'category_id'=>4]);
    ascCheck($status===200 && str_contains($overview,'View entry') && !str_contains($overview,'Score this entry') &&
        !str_contains($overview,'Wow points:') && !str_contains($overview,'Status / Score') &&
        !str_contains($overview,'Wow points recipient') && !str_contains($overview,'Feedback Added'),
        'Head-only category keeps the existing read-only rows and sees no private progress');
    ascCheck(as09Action('score_entry',['card_id'=>$card,'entry_id'=>$second])[0]===403,'Other judge draft editor is unavailable to the Head');
    as09Manager();
    ascCheck(as09Action('scorecard',['card_id'=>$card])[0]===403,'Management cannot read a judge draft');
    $headInvite = $scores->GetInvitationService()->inviteJudge($event,4,$head['judge_id'],bin2hex(random_bytes(16)));
    as09Login($head);
    $headCard = $scores->GetInvitationService()->acceptInvitation($headInvite['assignment_id'],bin2hex(random_bytes(16)))['card_id'];
    $headView = $service->getOwnCard($headCard);
    $service->savePatch($headCard,$wow($second,1),$headView['edit_version'],$headView['generation']);
    ascCheck($service->getOwnCard($headCard)['wow']['points']===1,'The Head on their own accepted card uses the ordinary wow rules');
    as09Login($judge);
    $cardRow = $db->GetRow('SELECT * FROM '.AwardsScoresContract::table('cards').' WHERE card_id=?',[$card]);
    $templateService = $scores->GetTemplateService();
    $portal = $templateService->load('','portal');
    $stock = file_get_contents(__DIR__.'/fixtures/dashboard/portal_030.tpl');
    $portal->set_content($stock);
    $portal->save();
    $scoreTemplate = $templateService->load('','score entry');
    $scoreTemplate->set_content(file_get_contents(__DIR__.'/fixtures/dashboard/score_entry_034.tpl'));
    $scoreTemplate->save();
    $summaryTemplate = $templateService->load('','scorecard');
    $summaryTemplate->set_content(file_get_contents(__DIR__.'/fixtures/dashboard/scorecard_0310.tpl'));
    $summaryTemplate->save();
    $cmsLifecycle->run('upgrade','0.3.10','0.3.11');
    ascCheck(str_contains($templateService->load('','portal')->get_content(),'editable_category.tpl') &&
        str_contains($templateService->load('','score entry')->get_content(),'data-score-feedback-heading') &&
        str_contains($templateService->load('','scorecard')->get_content(),'top_three_score'),
        'Recognised stock portal, score editor and scorecard upgrade to the current factories');
    $scoreTemplate = $templateService->load('','score entry');
    $scoreTemplate->set_content('Edited score entry');
    $scoreTemplate->save();
    $cmsLifecycle->run('upgrade','0.3.11','0.3.11');
    ascCheck(
        $templateService->load('','score entry')->get_content()==='Edited score entry' &&
        $db->GetRow('SELECT * FROM '.AwardsScoresContract::table('cards').' WHERE card_id=?',[$card])===$cardRow,
        'Edited score template and populated cards survive repeated upgrade');
});
echo 'Stage 10 scoring and live-roster verification: '.$GLOBALS['aej_checks']." checks passed.\n";
