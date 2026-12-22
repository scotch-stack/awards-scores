<?php
/** All business work joins the one Events runner. No nested owner coordinator. */
final class AwardsScoresTransactionCoordinator
{
    private $module; private $db; private $guards; private $sessions;
    public function __construct(AwardsScores $module) {
        $this->module=$module; $this->db=cmsms()->GetDb(); $this->guards=new \SplObjectStorage(); $this->sessions=new \SplObjectStorage();
    }
    public function run(callable $work,bool $exclusive=false) {
        return $this->module->GetJudgingService()->duringReadyOperation(function() use($work,$exclusive) { return $this->runReady($work,$exclusive); });
    }
    private function runReady(callable $work,bool $exclusive) {
        $this->module->GetJudgingService()->assertReady(); $deps=$this->module->GetDependenciesGateway();
        try { return $deps->events()->GetJudgingTransactionService()->run(function(AwardsEventsJudgingTransaction $tx) use($deps,$work,$exclusive) {
            $deps->events()->GetJudgingService()->lockMaintenanceGuard($tx);
            $deps->entries()->GetJudgingCoordinationService()->lockMaintenanceGuard($tx);
            $deps->judges()->GetJudgeService()->lockMaintenanceGuard($tx);
            $this->lockMaintenance($tx,$exclusive);
            try { return $work($tx); } finally { $this->forget($tx); }
        },'Awards Scores operation'); }
        catch (\Throwable $e) {
            // These owner/local storage failures escaped the callback, so the
            // Events runner acknowledged rollback. Do not retry automatically.
            // A COMMIT/rollback uncertainty has an Events exception wrapper and
            // is deliberately NOT translated or treated as a known refusal.
            if (($e instanceof AwardsEntriesJudgingStorageException || $e instanceof AwardsScoresJudgingStorageException) &&
                AwardsScoresContract::isWriteConflict($e)) {
                throw new AwardsScoresJudgingConcurrencyException('stale_version',$e);
            }
            throw $e;
        }
    }
    public function lockMaintenance(AwardsEventsJudgingTransaction $tx,bool $exclusive=false): void {
        $tx->assertActive($this->db);
        if (isset($this->sessions[$tx]) || (isset($this->guards[$tx]) && $exclusive && !$this->guards[$tx])) { throw new AwardsScoresJudgingConcurrencyException('unavailable'); }
        if (isset($this->guards[$tx])) { return; }
        $rows=AwardsScoresContract::rows($this->db,'SELECT state,schema_version FROM '.AwardsScoresContract::table('maintenance').' WHERE control_id=1 '.($exclusive?'FOR UPDATE':'LOCK IN SHARE MODE'));
        if (count($rows)!==1 || $rows[0]['state']!=='active' || (string)$rows[0]['schema_version']!=='1') { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
        $this->guards[$tx]=$exclusive;
    }
    /** Internal owned row lock, after the public Event and Entries gate locks. */
    public function lockSession(AwardsEventsJudgingTransaction $tx,array $gate): array {
        $tx->assertActive($this->db);
        if (!isset($this->guards[$tx])) { throw new AwardsScoresJudgingConcurrencyException('unavailable'); }
        AwardsScoresContract::keys($gate,['contract_version','event_id','category_id','region_id','generation','binding_key']);
        if ($gate['contract_version']!==1 || !is_int($gate['generation'])) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        $eventId=AwardsScoresContract::id($gate['event_id']); $categoryId=AwardsScoresContract::id($gate['category_id']);
        AwardsScoresContract::id($gate['region_id']); AwardsScoresContract::revision($gate['generation']); AwardsScoresContract::key($gate['binding_key']);
        $anchors=AwardsScoresContract::rows($this->db,'SELECT session_id FROM '.AwardsScoresContract::table('categories').' WHERE event_id=? AND category_id=?',[$eventId,$categoryId]);
        if (count($anchors)!==1) { throw new AwardsScoresJudgingDependencyException('provider_unavailable'); }
        $sessionId=AwardsScoresContract::id($anchors[0]['session_id']); $held=$this->sessions[$tx] ?? [];
        if ($held && !isset($held[$sessionId]) && $sessionId<max(array_keys($held))) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        // Re-enter only the published, idempotent owner locks. No internal
        // transaction tracking or array supplied by a caller is trusted.
        $deps=$this->module->GetDependenciesGateway(); $event=$deps->events()->GetJudgingService()->lockEventContext($tx,$eventId);
        $current=$deps->entries()->GetJudgingCoordinationService()->lockCategory($tx,$event,$categoryId);
        if ($current!==$gate) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        $rows=AwardsScoresContract::rows($this->db,'SELECT * FROM '.AwardsScoresContract::table('categories').' WHERE event_id=? AND category_id=? FOR UPDATE',[$eventId,$categoryId]);
        if (count($rows)!==1 || (int)$rows[0]['session_id']!==$sessionId || $rows[0]['binding_key']!==$gate['binding_key'] || (int)$rows[0]['region_id']!==$gate['region_id'] || (string)$rows[0]['generation']!==(string)$gate['generation']) {
            throw new AwardsScoresJudgingDependencyException('provider_unavailable');
        }
        $held[$sessionId]=$rows[0]; $this->sessions[$tx]=$held; return $rows[0];
    }
    /** Internal: a real authorised invitation/Head inspection may initialise. */
    public function ensureSession(AwardsEventsJudgingTransaction $tx,array $gate): array {
        $tx->assertActive($this->db);
        if (!isset($this->guards[$tx])) { throw new AwardsScoresJudgingConcurrencyException('unavailable'); }
        $deps=$this->module->GetDependenciesGateway();
        $event=$deps->events()->GetJudgingService()->lockEventContext($tx,AwardsScoresContract::id($gate['event_id'] ?? null));
        $current=$deps->entries()->GetJudgingCoordinationService()->lockCategory($tx,$event,AwardsScoresContract::id($gate['category_id'] ?? null));
        if ($current!==$gate) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        $rows=AwardsScoresContract::rows($this->db,'SELECT session_id FROM '.AwardsScoresContract::table('categories').' WHERE event_id=? AND category_id=?',[$gate['event_id'],$gate['category_id']]);
        if ($rows || $gate['binding_key']!==null) { return $this->lockSession($tx,$gate); }
        $key=bin2hex(random_bytes(16));
        $gate=$deps->entries()->GetJudgingCoordinationService()->bindCategory($tx,$gate,$key);
        AwardsScoresContract::execute($this->db,'INSERT INTO '.AwardsScoresContract::table('categories').
            ' (event_id,category_id,region_id,binding_key,generation,created_at) VALUES (?,?,?,?,?,?)',
            [$gate['event_id'],$gate['category_id'],$gate['region_id'],$key,$gate['generation'],gmdate('Y-m-d H:i:s')]);
        return $this->lockSession($tx,$gate);
    }
    public function forget(AwardsEventsJudgingTransaction $tx): void {
        $this->guards->detach($tx); $this->sessions->detach($tx);
    }
    public function prepareUninstall(): void {
        $this->run(function(AwardsEventsJudgingTransaction $tx) {
            // Normal sessions independently block teardown. The existing
            // published Events inventory also refuses orphaned permanent markers;
            // no global Entries SQL or new dependency API is invented.
            AwardsScoresSchema::assertEmpty($this->db);
            $this->module->GetDependenciesGateway()->assertNoPermanentBindings();
            AwardsScoresContract::execute($this->db,'UPDATE '.AwardsScoresContract::table('maintenance')." SET state='removing' WHERE control_id=1");
        },true);
    }
}
