<?php
/** Nonrecursive decision: validated owner scope and current owned facts. */
final class AwardsScoresJudgingAccessProvider implements AwardsEntriesJudgingAccessProvider
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function getContractVersion(): int { return 1; }
    private function deny(array $scope,array $requester,string $operation): array {
        $this->module->GetJudgingService()->assertReady();
        AwardsScoresContract::keys($scope,['event','category_id','region_id','entry_id','content_revision','generation']);
        AwardsScoresContract::keys($requester,['realm','id']);
        if ($requester['realm']!=='mams' || !in_array($operation,['detail','profile','evidence','mark'],true) || !is_array($scope['event'])) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        AwardsScoresContract::id($requester['id']); AwardsScoresContract::id($scope['category_id']); AwardsScoresContract::id($scope['region_id']);
        AwardsScoresContract::id($scope['event']['event_id'] ?? null); AwardsScoresContract::revision($scope['generation']);
        if ($scope['entry_id']!==null) { AwardsScoresContract::id($scope['entry_id']); AwardsScoresContract::revision($scope['content_revision']); }
        elseif ($scope['content_revision']!==null) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        $deny=['contract_version'=>1,'allowed'=>false,'role'=>null,'judge_id'=>null,'reason'=>'denied'];
        if ($operation==='mark' && $scope['entry_id']===null) { return $deny; }
        $auth=$this->module->GetAuthorizationService(); $deps=$this->module->GetDependenciesGateway();
        $eventId=AwardsScoresContract::id($scope['event']['event_id']);
        try { [$actor]=$auth->judge(); $event=$deps->events()->GetJudgingService()->getEventContext($eventId); $auth->readable($event); }
        catch (AwardsScoresJudgingAuthorizationException $e) { return $deny; }
        if ($actor->getId()!==$requester['id'] || $event!==$scope['event'] || $scope['region_id']!==$event['region_id']) { return $deny; }
        return $this->module->GetTransactionCoordinator()->run(function($tx) use($deps,$auth,$actor,$event,$scope,$deny,$operation) {
            $locked=$deps->events()->GetJudgingService()->lockEventContext($tx,$event['event_id']);
            if ($locked!==$event) { return $deny; }
            $auth->readable($locked);
            $gate=$deps->entries()->GetJudgingCoordinationService()->lockCategory($tx,$locked,$scope['category_id']);
            $eligible=$deps->judges()->GetJudgeService()->lockEligibility($tx,$actor->getJudgeId());
            if ($eligible['account_eligible']!==true || $eligible['terms_accepted']!==true || $eligible['mams_user_id']!==$actor->getId() || $gate['generation']!==$scope['generation']) { return $deny; }
            $head=$locked['head_judge_id']===$actor->getJudgeId();
            if ($gate['binding_key']===null && (!$head || $operation==='mark')) { return $deny; }
            // First real Head inspection binds without inventing an assignment.
            $session=$head?$this->module->GetTransactionCoordinator()->ensureSession($tx,$gate):$this->module->GetTransactionCoordinator()->lockSession($tx,$gate);
            $headRead = $head && $operation !== 'mark';
            if ($auth->excluded((int)$session['session_id'],$actor->getJudgeId(),$headRead)) { return $deny; }
            $assignments=AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT assignment_id FROM '.AwardsScoresContract::table('assignments').
                " WHERE session_id=? AND judge_id=? AND state='accepted' AND active_slot=1 FOR UPDATE",[(int)$session['session_id'],$actor->getJudgeId()]);
            if ($operation==='mark') {
                if (!$assignments || $session['state']!=='open') { return $deny; }
                $cards=AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT card_id FROM '.AwardsScoresContract::table('cards').
                    " WHERE assignment_id=? AND session_id=? AND judge_id=? AND state='draft' AND generation=? FOR UPDATE",
                    [(int)$assignments[0]['assignment_id'],(int)$session['session_id'],$actor->getJudgeId(),$gate['generation']]);
                if (count($cards)!==1) { return $deny; }
                $participants=$deps->entries()->GetJudgingCoordinationService()->getParticipantsLocked($tx,$gate);
                if ((array_column($participants['entries'],'content_revision','entry_id')[$scope['entry_id']] ?? null)!==$scope['content_revision']) { return $deny; }
            }
            $role=$assignments?'judge':($head?'head_judge':null);
            if ($role===null) { return $deny; }
            [$current]=$auth->judge(); $auth->same($actor,$current);
            return ['contract_version'=>1,'allowed'=>true,'role'=>$role,'judge_id'=>$actor->getJudgeId(),'reason'=>null];
        });
    }
    public function authorizeCategory(array $validatedScope,array $requester,string $operation): array {
        return $this->module->GetJudgingService()->duringReadyOperation(function() use($validatedScope,$requester,$operation) { return $this->deny($validatedScope,$requester,$operation); });
    }
    public function authorizeEntry(array $validatedScope,array $requester,string $operation): array {
        return $this->authorizeCategory($validatedScope,$requester,$operation);
    }
}
