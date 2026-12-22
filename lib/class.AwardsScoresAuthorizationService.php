<?php
/** Scores authority is resolved independently of dependency presentation actors. */
final class AwardsScoresAuthorizationService
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function manager(array $event): AwardsScoresActor {
        $resolver=$this->module->GetActorResolver();
        $actor=$this->module->IsAdminModuleRequest() ? $resolver->resolveCentralAdmin() : $resolver->resolveRegionalOwner();
        if ($actor->getRealm()==='regional_owner' && $actor->getRegionId()!==AwardsScoresContract::id($event['region_id'] ?? null)) {
            throw new AwardsScoresJudgingAuthorizationException('denied');
        }
        return $actor;
    }
    public function judge(bool $terms=true): array {
        $context=$this->module->GetActorResolver()->resolveJudgeContext();
        $actor=new AwardsScoresActor('judge',$context['mams_user_id'],null,$context['judge_id']);
        if ($context['judge_id']!==$actor->getJudgeId() || $context['mams_user_id']!==$actor->getId() ||
            $context['account_eligible']!==true || ($terms && $context['terms_accepted']!==true)) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        return [$actor,$context];
    }
    public function same(AwardsScoresActor $before,AwardsScoresActor $after): void {
        if (!$before->same($after)) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
    }
    public function open(array $event): void {
        if (($event['status'] ?? null)!=='open') { throw new AwardsScoresJudgingAuthorizationException('denied'); }
    }
    public function readable(array $event): void {
        $this->open($event);
        if (!is_string($event['applications_close_utc'] ?? null) || gmdate('Y-m-d H:i:s')<$event['applications_close_utc']) {
            throw new AwardsScoresJudgingAuthorizationException('denied');
        }
    }
    /** The access provider may allow a conflict only for the current Head's read access. */
    public function excluded(int $sessionId,int $judgeId,bool $allowHeadConflict=false): bool {
        $states = $allowHeadConflict ? "('withdrawn','replaced')" : "('conflicted','withdrawn','replaced')";
        return (bool)AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT assignment_id FROM '.AwardsScoresContract::table('assignments').
            " WHERE session_id=? AND judge_id=? AND state IN $states",[$sessionId,$judgeId]);
    }
}
