<?php
/** Dependencies are independent packages accessed only through public contracts. */
final class AwardsScoresDependencies
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function module(string $name) {
        try {
            $minimum=$this->module->GetDependencies()[$name] ?? null; $owner=\cms_utils::get_module($name);
            if (!$minimum || !is_object($owner) || !method_exists($owner,'GetVersion') || version_compare($owner->GetVersion(),$minimum,'<')) { throw new \RuntimeException(); }
            return $owner;
        } catch (\Throwable $e) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable',$e); }
    }
    public function events() { return $this->module('AwardsEvents'); }
    public function entries() { return $this->module('AwardsEntries'); }
    public function judges() { return $this->module('AwardsJudges'); }
    public function assertReady(): void {
        try {
            foreach (array_keys($this->module->GetDependencies()) as $name) { $this->module($name); }
            $contracts=[[$this->events()->GetJudgingService(),'AwardsEvents:judging:1'],
                [$this->events()->GetJudgingTransactionService(),'AwardsEvents:judging:1'],
                [$this->entries()->GetJudgingService(),'AwardsEntries:judging:1'],
                [$this->entries()->GetJudgingCoordinationService(),'AwardsEntries:judging:1'],
                [$this->judges()->GetJudgeService(),'AwardsJudges:identity:1']];
            foreach ($contracts as [$service,$schema]) {
                $caps=$service->getCapabilities(); AwardsScoresContract::keys($caps,['contract_version','schema_contract','ready','reason']);
                if ($caps['contract_version']!==1 || $caps['schema_contract']!==$schema || $caps['ready']!==true || $caps['reason']!==null) { throw new \RuntimeException(); }
            }
        } catch (\Throwable $e) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable',$e); }
    }
    /** Destructive admission only: use the documented read-only owner report,
     * retaining its real admin/Reset Awards Operational Data permission gate.
     * Events' durable marker also detects a binding whose Scores state is lost.
     */
    public function assertNoPermanentBindings(): void {
        try {
            $events=$this->events(); $report=$events->GetOperationalResetService(); $caps=$report->capabilities();
            if (($caps['contract_version'] ?? null)!==1 || ($caps['owner'] ?? null)!=='AwardsEvents' ||
                ($caps['schema_contract'] ?? null)!=='AwardsEvents:reset-report:1' || ($caps['inventory'] ?? null)!==true) { throw new \RuntimeException(); }
            $inventory=$report->inventory();
            AwardsScoresContract::keys($inventory,['contract_version','owner','release','scope','records','schema_fingerprint','reset_available','blockers','observational_only']);
            if ($inventory['contract_version']!==1 || $inventory['owner']!=='AwardsEvents' || $inventory['release']!==$events->GetVersion() ||
                $inventory['scope']!=='installation_all_regions_all_statuses' || $inventory['observational_only']!==true ||
                !is_array($inventory['records'])) { throw new \RuntimeException(); }
            $records=[];
            foreach ($inventory['records'] as $record) {
                if (!is_array($record)) { throw new \RuntimeException(); }
                AwardsScoresContract::keys($record,['record_type','count','preserved']);
                if (!is_string($record['record_type']) || isset($records[$record['record_type']]) || !is_int($record['count']) || $record['count']<0 || !is_bool($record['preserved'])) { throw new \RuntimeException(); }
                $records[$record['record_type']]=$record['count'];
            }
            if (!array_key_exists('judging_bindings',$records)) { throw new \RuntimeException(); }
        } catch (\Throwable $e) { throw new AwardsScoresJudgingDependencyException('dependency_unavailable',$e); }
        if ($records['judging_bindings']!==0) { throw new AwardsScoresJudgingConcurrencyException('participants_locked'); }
    }
}
