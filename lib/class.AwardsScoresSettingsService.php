<?php
final class AwardsScoresSettingsService
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function initialize(): void {
        if ($this->module->GetPreference('portal_page_id','__missing__')==='__missing__') { $this->module->SetPreference('portal_page_id','0'); }
        if ($this->module->GetPreference('judges_page_id','__missing__')==='__missing__') { $this->module->SetPreference('judges_page_id','0'); }
    }
    public function getSettings(): array {
        $value=$this->module->GetPreference('portal_page_id','0');
        $judges=$this->module->GetPreference('judges_page_id','0');
        return ['portal_page_id'=>$value===0 || $value==='0' ? 0 : AwardsScoresContract::id($value),
            'judges_page_id'=>$judges===0 || $judges==='0' ? 0 : AwardsScoresContract::id($judges)];
    }
    public function save($pageId,AwardsScoresActor $actor,$judgesPageId=null): array {
        $current=$this->module->GetActorResolver()->revalidate($actor);
        if ($current->getRealm()!=='central_admin') { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        $pageId=$pageId==='' || $pageId==='0' || $pageId===0 ? 0 : AwardsScoresContract::id($pageId);
        if ($pageId && !ContentOperations::get_instance()->LoadContentFromId($pageId)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        $judgesPageId=$judgesPageId===null ? $this->getSettings()['judges_page_id'] : ($judgesPageId==='' || $judgesPageId===0 || $judgesPageId==='0' ? 0 : AwardsScoresContract::id($judgesPageId));
        if ($judgesPageId) { $this->module->GetPortalService()->pageUrl($judgesPageId); }
        // Preferences are CMSMS-owned and may be nontransactional. Hold the
        // Scores maintenance exclusion, but do not promise preference rollback.
        $deps=$this->module->GetDependenciesGateway(); $deps->assertReady();
        $deps->events()->GetJudgingTransactionService()->run(function(AwardsEventsJudgingTransaction $tx) use($pageId,$actor,$judgesPageId) {
            $this->module->GetDependenciesGateway()->events()->GetJudgingService()->lockMaintenanceGuard($tx);
            $this->module->GetTransactionCoordinator()->lockMaintenance($tx,true);
            $this->module->GetActorResolver()->revalidate($actor);
            $this->module->SetPreference('portal_page_id',(string)$pageId);
            $this->module->SetPreference('judges_page_id',(string)$judgesPageId);
        },'Awards Scores settings');
        return $this->getSettings();
    }
}
