<?php
final class AwardsScoresActorResolver
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function resolveCentralAdmin(): AwardsScoresActor {
        if (!$this->module->IsAdminModuleRequest() || !$this->module->CheckPermission(AwardsScores::MANAGE_PERMISSION)) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        return new AwardsScoresActor('central_admin',AwardsScoresContract::id(get_userid(false)));
    }
    public function resolveRegionalOwner(): AwardsScoresActor {
        if ($this->module->IsAdminModuleRequest()) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        try {
            $deps=$this->module->GetDependenciesGateway(); $api=$deps->module('MAMS')->get_api();
            if (!$api->LoggedIn()) { throw new \RuntimeException(); }
            $id=AwardsScoresContract::id($api->LoggedInId());
            $regions=$deps->module('Regions')->GetRegionService(); $region=$regions->resolveActiveRegionForCurrentMamsUser();
            $regionId=AwardsScoresContract::id($region['region_id'] ?? null);
            $active=$regions->getActiveRegionById($regionId);
            if (!is_array($active) || AwardsScoresContract::id($active['region_id'] ?? null)!==$regionId) { throw new \RuntimeException(); }
            return new AwardsScoresActor('regional_owner',$id,$regionId);
        } catch (\Throwable $e) { throw new AwardsScoresJudgingAuthorizationException('denied',$e); }
    }
    public function resolveJudge(): AwardsScoresActor {
        $context=$this->resolveJudgeContext();
        return new AwardsScoresActor('judge',AwardsScoresContract::id($context['mams_user_id']),null,AwardsScoresContract::id($context['judge_id']));
    }
    /** Fresh published context, shared by actor and agreement validation. */
    public function resolveJudgeContext(): array {
        if ($this->module->IsAdminModuleRequest()) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        try {
            $context=$this->module->GetDependenciesGateway()->judges()->GetJudgeService()->getCurrentJudgeContext();
            AwardsScoresContract::keys($context,['contract_version','judge_id','mams_user_id','home_region_id','account_eligible','terms_accepted']);
            if ($context['contract_version']!==1 || $context['account_eligible']!==true || !is_bool($context['terms_accepted'])) { throw new \RuntimeException(); }
            AwardsScoresContract::id($context['mams_user_id']); AwardsScoresContract::id($context['judge_id']); AwardsScoresContract::id($context['home_region_id']);
            return $context;
        } catch (\Throwable $e) { throw new AwardsScoresJudgingAuthorizationException('denied',$e); }
    }
    public function revalidate(AwardsScoresActor $actor): AwardsScoresActor {
        switch ($actor->getRealm()) {
            case 'central_admin': $current=$this->resolveCentralAdmin(); break;
            case 'regional_owner': $current=$this->resolveRegionalOwner(); break;
            case 'judge': $current=$this->resolveJudge(); break;
            default: throw new AwardsScoresJudgingAuthorizationException('denied');
        }
        if (!$actor->same($current)) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        return $current;
    }
}
