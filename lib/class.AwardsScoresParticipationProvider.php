<?php
/** Exact Event participation, independent of marks and public rendering. */
final class AwardsScoresParticipationProvider implements AwardsJudgesParticipationProvider
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function getContractVersion(): int { return 1; }
    public function hasAcceptedParticipation(int $eventId,int $judgeId): array {
        AwardsScoresContract::id($eventId); AwardsScoresContract::id($judgeId);
        $this->module->GetJudgingService()->assertReady();
        $rows=AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT a.assignment_id FROM '.AwardsScoresContract::table('assignments').' a JOIN '.AwardsScoresContract::table('categories').
            " s ON s.session_id=a.session_id WHERE s.event_id=? AND a.judge_id=? AND a.state='accepted' AND a.active_slot=1",[$eventId,$judgeId]);
        return ['contract_version'=>1,'event_id'=>$eventId,'judge_id'=>$judgeId,'accepted'=>(bool)$rows];
    }
}
