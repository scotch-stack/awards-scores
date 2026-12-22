<?php
final class AwardsScoresJudgingService
{
    private $module; private $readyDepth=0;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function getCapabilities(): array {
        $reason=null;
        try { AwardsScoresSchema::assertRuntime(cmsms()->GetDb()); }
        catch (AwardsScoresJudgingStorageException $e) { $reason='storage_unavailable'; }
        catch (\Throwable $e) { $reason='unsupported_runtime'; }
        if ($reason===null) {
            try { AwardsScoresSchema::assertStorage(cmsms()->GetDb()); }
            catch (AwardsScoresJudgingStorageException $e) { $reason=$e->getReasonCode()==='upgrade_required'?'upgrade_required':'storage_unavailable'; }
            catch (\Throwable $e) { $reason='storage_unavailable'; }
        }
        if ($reason===null) {
            try { $this->module->GetDependenciesGateway()->assertReady(); }
            catch (\Throwable $e) { $reason='dependency_unavailable'; }
        }
        if ($reason===null) {
            try { $this->module->GetSettingsService()->getSettings(); }
            catch (\Throwable $e) { $reason='configuration_required'; }
        }
        return ['contract_version'=>1,'schema_contract'=>'AwardsScores:judging:1','ready'=>$reason===null,'reason'=>$reason];
    }
    public function assertReady(): void {
        if ($this->readyDepth>0) { return; }
        $caps=$this->getCapabilities();
        if (!$caps['ready']) { throw new AwardsScoresJudgingDependencyException($caps['reason']); }
    }
    /** Internal operation scope only. Never memoise identities, grants or data.
     * getCapabilities() itself remains a fresh read on every explicit call.
     * Joining maintenance guards still validate live storage on the transaction.
     */
    public function duringReadyOperation(callable $work) {
        if ($this->readyDepth>0) { return $work(); }
        $this->assertReady();
        $deps=$this->module->GetDependenciesGateway();
        $events=$deps->events()->GetJudgingService();
        $entries=$deps->entries()->GetJudgingService();
        $judges=$deps->judges()->GetJudgeService();
        foreach ([$events,$entries,$judges] as $owner) {
            if (!method_exists($owner,'duringReadyOperation')) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
        }
        return $events->duringReadyOperation(function() use($entries,$judges,$work) {
            return $entries->duringReadyOperation(function() use($judges,$work) {
                return $judges->duringReadyOperation(function() use($work) {
                    ++$this->readyDepth;
                    try { return $work(); } finally { --$this->readyDepth; }
                });
            });
        });
    }
    public function lockMaintenanceGuard(AwardsEventsJudgingTransaction $tx): void {
        $this->assertReady(); $this->module->GetTransactionCoordinator()->lockMaintenance($tx);
    }
}
