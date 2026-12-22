<?php
/** Bounded screen models; Entries remains the sole owner of private content. */
final class AwardsScoresPortalService
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    /** Local UI decision only; Entries remains authoritative for content access. */
    public function categoryConflictAssignment($eventId,$categoryId): ?int {
        return $this->draftNavigation($eventId,$categoryId)['conflict_assignment_id'];
    }
    public function draftNavigation($eventId,$categoryId): array {
        $eventId=AwardsScoresContract::id($eventId); $categoryId=AwardsScoresContract::id($categoryId);
        $this->module->GetJudgingService()->assertReady(); $auth=$this->module->GetAuthorizationService();
        $empty=['card_id'=>null,'conflict_assignment_id'=>null];
        try { [$actor]=$auth->judge(); }
        catch (AwardsScoresJudgingAuthorizationException $e) { return $empty; }
        $auth->readable($this->module->GetDependenciesGateway()->events()->GetJudgingService()->getEventContext($eventId));
        $cards = AwardsScoresContract::table('cards');
        $marks = AwardsScoresContract::table('marks');
        $wow = AwardsScoresContract::table('wow');
        $feedback = AwardsScoresContract::table('feedback');
        $rows=AwardsScoresContract::rows(cmsms()->GetDb(),"SELECT a.assignment_id,c.card_id,
            (EXISTS (SELECT 1 FROM $marks WHERE card_id=c.card_id)
             OR EXISTS (SELECT 1 FROM $wow WHERE card_id=c.card_id)
             OR EXISTS (SELECT 1 FROM $feedback WHERE card_id=c.card_id)) AS has_scoring
            FROM ".AwardsScoresContract::table('assignments').
            ' a JOIN '.AwardsScoresContract::table('categories')." s ON s.session_id=a.session_id
            JOIN $cards c ON c.assignment_id=a.assignment_id AND c.state='draft'
            WHERE s.event_id=? AND s.category_id=? AND s.state='open' AND a.judge_id=? AND a.state='accepted' AND a.active_slot=1",
            [$eventId,$categoryId,$actor->getJudgeId()]);
        if (count($rows)>1) { throw new AwardsScoresJudgingStorageException(); }
        [$current]=$auth->judge(); $auth->same($actor,$current);
        if (!$rows) { return $empty; }
        return ['card_id'=>AwardsScoresContract::id($rows[0]['card_id']),
            'conflict_assignment_id'=>(int)$rows[0]['has_scoring']===0 ? AwardsScoresContract::id($rows[0]['assignment_id']) : null];
    }
    public function invitations(): array {
        return $this->module->GetJudgingService()->duringReadyOperation(function() { return $this->readInvitations(); });
    }
    private function readInvitations(): array {
        $this->module->GetJudgingService()->assertReady(); $auth=$this->module->GetAuthorizationService(); [$actor,$context]=$auth->judge(false);
        $rows=AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT a.assignment_id,a.state,s.event_id,s.category_id,s.state AS category_state,c.card_id FROM '.
            AwardsScoresContract::table('assignments').' a JOIN '.AwardsScoresContract::table('categories').' s ON s.session_id=a.session_id LEFT JOIN '.
            AwardsScoresContract::table('cards')." c ON c.assignment_id=a.assignment_id AND c.state='draft'
            WHERE a.judge_id=? ORDER BY s.event_id,s.category_id,a.assignment_id",[$actor->getJudgeId()]);
        $result=[]; $events=$this->module->GetDependenciesGateway()->events()->GetJudgingService();
        foreach ($rows as $row) {
            $recipe=$events->getCategoryRecipe((int)$row['event_id'],(int)$row['category_id']); $event=$recipe['event'];
            $entriesOpen=$event['status']==='open' && gmdate('Y-m-d H:i:s')>=$event['applications_close_utc'] &&
                $row['state']==='accepted' && $context['terms_accepted']===true;
            $progress=null;
            if ($entriesOpen && $row['category_state']==='open' && $row['card_id']!==null) {
                try {
                    $draft=$this->module->GetScoringService()->getOwnProgress((int)$row['card_id']);
                    $scored=count($draft['scored_entry_ids']);
                    $progress=['scored'=>$scored,'unscored'=>$draft['entry_count']-$scored,'wow_points'=>$draft['wow_points']];
                } catch (AwardsScoresJudgingAuthorizationException | AwardsScoresJudgingConcurrencyException $e) {
                    // This card changed between discovery and the live locked read.
                }
            }
            $result[]=['assignment_id'=>(int)$row['assignment_id'],'state'=>$row['state'],'event_id'=>$event['event_id'],'category_id'=>(int)$row['category_id'],
                'event_title'=>$event['title'],'category_name'=>$recipe['category']['display_name'],'event_open'=>$event['status']==='open',
                'entries_open'=>$entriesOpen,'progress'=>$progress,
                'can_respond'=>$event['status']==='open' && $row['state']==='pending' && $context['terms_accepted']===true];
        }
        $headEvents=$context['terms_accepted']===true ? $this->headEvents($actor) : [];
        [$current,$currentContext]=$auth->judge(false); $auth->same($actor,$current);
        if ($currentContext['terms_accepted']!==$context['terms_accepted']) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        return ['terms_accepted'=>$context['terms_accepted'],'invitations'=>$result,'head_events'=>$headEvents];
    }
    private function headEvents(AwardsScoresActor $actor): array {
        $events=$this->module->GetDependenciesGateway()->events()->GetJudgingService();
        $discovery=$events->listHeadJudgeEventContexts($actor->getJudgeId());
        if (!is_array($discovery) || array_diff(array_keys($discovery),['contract_version','judge_id','events']) ||
            ($discovery['contract_version'] ?? null)!==1 || ($discovery['judge_id'] ?? null)!==$actor->getJudgeId() || !is_array($discovery['events'] ?? null)) {
            throw new AwardsScoresJudgingDependencyException('dependency_unavailable');
        }
        $result=[]; $seen=[]; $regions=$this->module->GetDependenciesGateway()->module('Regions')->GetRegionService();
        foreach ($discovery['events'] as $candidate) {
            if (!is_array($candidate) || ($candidate['contract_version'] ?? null)!==1 || ($candidate['head_judge_id'] ?? null)!==$actor->getJudgeId() ||
                ($candidate['status'] ?? null)!=='open') { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
            $eventId=AwardsScoresContract::id($candidate['event_id'] ?? null);
            if (isset($seen[$eventId])) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
            $seen[$eventId]=true;
            // Discovery is a candidate list, never a cached appointment/access grant.
            $event=$events->getEventContext($eventId);
            if ($event['head_judge_id']!==$actor->getJudgeId() || $event['status']!=='open') { continue; }
            $region=$regions->getActiveRegionById($event['region_id']);
            if ($region!==null && (!is_array($region) || ($region['region_id'] ?? null)!==$event['region_id'])) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
            $label=$region['display_name'] ?? $region['name'] ?? $this->module->Lang('region_identifier',$event['region_id']);
            if (!is_string($label)) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
            $result[]=['event_id'=>$eventId,'region_id'=>$event['region_id'],'title'=>$event['title'],'region_label'=>$label];
        }
        return $result;
    }
    public function management($eventId): array {
        $this->module->GetJudgingService()->assertReady(); $eventId=AwardsScoresContract::id($eventId);
        $deps=$this->module->GetDependenciesGateway(); $auth=$this->module->GetAuthorizationService();
        $event=$deps->events()->GetJudgingService()->getEventContext($eventId); $actor=$auth->manager($event);
        $categories=$deps->events()->GetEventService()->listEventCategorySummaries($eventId);
        $pool=$deps->judges()->GetJudgeService()->listSelectionFacts($event['region_id']);
        AwardsScoresContract::keys($pool,['contract_version','choices']);
        if ($pool['contract_version']!==1 || !is_array($pool['choices'])) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
        $seen=[];
        foreach ($pool['choices'] as $choice) {
            if (!is_array($choice)) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
            AwardsScoresContract::keys($choice,['judge_id','display_name','company_name','home_region_id']);
            $choiceId=AwardsScoresContract::id($choice['judge_id']); AwardsScoresContract::id($choice['home_region_id']);
            if (isset($seen[$choiceId]) || !is_string($choice['display_name']) || trim($choice['display_name'])==='' || !is_string($choice['company_name'])) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
            $seen[$choiceId]=true;
        }
        $rows=AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT a.assignment_id,a.judge_id,a.state,s.category_id FROM '.AwardsScoresContract::table('assignments').
            ' a JOIN '.AwardsScoresContract::table('categories').' s ON s.session_id=a.session_id WHERE s.event_id=? ORDER BY s.category_id,a.assignment_id',[$eventId]);
        $names=[]; foreach ($pool['choices'] as $choice) { $names[$choice['judge_id']]=$choice['display_name']; }
        $labels=[]; foreach ($categories as $category) { $labels[$category['category_id']]=$category['display_name']; }
        $messages=AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT o.operation_key,o.state FROM '.AwardsScoresContract::table('outbox').
            ' o JOIN '.AwardsScoresContract::table('categories').' s ON s.session_id=o.session_id WHERE s.event_id=?',[$eventId]);
        $notifications=[]; foreach ($messages as $message) { $notifications[$message['operation_key']]=$message['state']; }
        foreach ($rows as &$row) {
            $row['category_name']=$labels[$row['category_id']] ?? (string)$row['category_id'];
            $row['judge_name']=$names[$row['judge_id']] ?? $this->module->Lang('judge_identifier',(int)$row['judge_id']);
            $row['notification_state']=$notifications[hash('sha256','category_invitation:'.$row['assignment_id'])] ?? null;
            $row['conflict_notification_state']=$notifications[hash('sha256','initial_conflict:'.$row['assignment_id'])] ?? null;
        } unset($row);
        $auth->same($actor,$auth->manager($deps->events()->GetJudgingService()->getEventContext($eventId)));
        return ['event'=>$event,'categories'=>$categories,'choices'=>$pool['choices'],'assignments'=>$rows];
    }
    public function head($eventId): array {
        $this->module->GetJudgingService()->assertReady(); $eventId=AwardsScoresContract::id($eventId); $auth=$this->module->GetAuthorizationService(); [$actor]=$auth->judge();
        $deps=$this->module->GetDependenciesGateway(); $event=$deps->events()->GetJudgingService()->getEventContext($eventId);
        if ($event['head_judge_id']!==$actor->getJudgeId()) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        $categories=$deps->events()->GetEventService()->listEventCategorySummaries($eventId);
        [$current]=$auth->judge(); $auth->same($actor,$current);
        return ['event'=>$event,'categories'=>$categories,'entries_open'=>$event['status']==='open' && gmdate('Y-m-d H:i:s')>=$event['applications_close_utc']];
    }
    /** Validated fixed local CMSMS destination, never a browser return URL. */
    public function pageUrl($pageId): string {
        $pageId=AwardsScoresContract::id($pageId); $page=ContentOperations::get_instance()->LoadContentFromId($pageId);
        if (!is_object($page) || !method_exists($page,'Active') || !$page->Active()) { throw new AwardsScoresJudgingDependencyException('configuration_required'); }
        $url=$page->GetURL(); $parts=is_string($url)?parse_url($url):false; $base=parse_url(cmsms()->GetConfig()['root_url'] ?? '');
        if (!$parts || !$base || !in_array(strtolower($parts['scheme'] ?? ''),['http','https'],true) ||
            strtolower($parts['host'] ?? '')!==strtolower($base['host'] ?? '') || ($parts['port'] ?? null)!==($base['port'] ?? null) || isset($parts['user']) || isset($parts['pass'])) {
            throw new AwardsScoresJudgingDependencyException('configuration_required');
        }
        return $url;
    }
    public function judgeLinks(): array {
        $page=$this->module->GetSettingsService()->getSettings()['judges_page_id'];
        if (!$page) { return []; }
        $this->pageUrl($page); $judges=$this->module->GetDependenciesGateway()->judges(); $links=[];
        foreach (['profile','training'] as $action) { $links[$action]=html_entity_decode($judges->CreateLink('cntnt01',$action,$page,'',[],'',true),ENT_QUOTES,'UTF-8'); }
        return $links;
    }
    public function entry($entryId): array {
        return $this->module->GetJudgingService()->duringReadyOperation(function() use($entryId) { return $this->readEntry($entryId); });
    }
    private function readEntry($entryId): array {
        $model=$this->module->GetDependenciesGateway()->entries()->GetReadOnlyPresentationService()->getJudgingEntry($entryId);
        // Retain old saved-template variables; all formatting still belongs to Entries.
        return array_replace($model,['presentation'=>$model,'questions'=>$model['answers'],
            'profile'=>$model['profile']['all_rows'],'profile_available'=>$model['profile']['available']]);
    }
}
