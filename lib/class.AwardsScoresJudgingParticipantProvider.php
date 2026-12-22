<?php
final class AwardsScoresJudgingParticipantProvider implements AwardsEntriesJudgingParticipantProvider
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function getContractVersion(): int { return 1; }
    public function lockMaintenanceGuard(AwardsEventsJudgingTransaction $tx): void {
        // Entries already holds Events/Entries guards when it invokes this.
        $this->module->GetJudgingService()->assertReady();
        $this->module->GetDependenciesGateway()->judges()->GetJudgeService()->lockMaintenanceGuard($tx);
        $this->module->GetJudgingService()->lockMaintenanceGuard($tx);
    }
    public function lockCategoryState(AwardsEventsJudgingTransaction $tx,array $lockedCategory): array {
        $this->module->GetJudgingService()->assertReady();
        $row=$this->module->GetTransactionCoordinator()->lockSession($tx,$lockedCategory);
        if (!in_array($row['state'],['open','closed'],true) || !in_array((string)$row['ever_confirmed'],['0','1'],true)) { throw new AwardsScoresJudgingStorageException(); }
        $cards=AwardsScoresContract::rows(cmsms()->GetDb(),'SELECT card_id,state FROM '.AwardsScoresContract::table('cards').' WHERE session_id=? ORDER BY card_id FOR UPDATE',[(int)$row['session_id']]);
        $submitted=0;
        foreach ($cards as $card) {
            if (!in_array($card['state'],['draft','submitted','confirmed'],true)) { throw new AwardsScoresJudgingStorageException(); }
            if ($card['state']==='submitted') { ++$submitted; }
        }
        return ['contract_version'=>1,'binding_key'=>$row['binding_key'],'category_state'=>$row['state'],
            'submitted_count'=>$submitted,'ever_confirmed'=>(string)$row['ever_confirmed']==='1'];
    }
    public function applyParticipantChange(AwardsEventsJudgingTransaction $tx,array $lockedState,array $change): array {
        try { return $this->applyChange($tx,$lockedState,$change); }
        catch (AwardsScoresJudgingStorageException $e) {
            if (AwardsScoresContract::isWriteConflict($e)) { throw new AwardsScoresJudgingConcurrencyException('stale_version',$e); }
            throw $e;
        }
    }
    private function applyChange(AwardsEventsJudgingTransaction $tx,array $lockedState,array $change): array {
        $tx->assertActive(cmsms()->GetDb());
        AwardsScoresContract::keys($lockedState,['contract_version','binding_key','category_state','submitted_count','ever_confirmed']);
        AwardsScoresContract::keys($change,['operation_id','event_id','category_id','entry_id','kind','old_generation','new_generation','old_content_revision','new_content_revision','discard_token']);
        AwardsScoresContract::key($change['operation_id']); AwardsScoresContract::id($change['entry_id']);
        if (!in_array($change['kind'],['admit','remove','revise'],true) ||
            ($change['discard_token']!==null && !is_string($change['discard_token'])) ||
            $change['new_generation']!==AwardsScoresContract::nextRevision($change['old_generation'])) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        foreach (['old_content_revision','new_content_revision'] as $key) { if ($change[$key]!==null) { AwardsScoresContract::revision($change[$key]); } }
        if (($change['kind']==='admit')!==($change['old_content_revision']===null) || ($change['kind']==='remove')!==($change['new_content_revision']===null) ||
            ($change['kind']==='revise' && $change['new_content_revision']!==AwardsScoresContract::nextRevision($change['old_content_revision']))) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        $deps=$this->module->GetDependenciesGateway();
        $event=$deps->events()->GetJudgingService()->lockEventContext($tx,AwardsScoresContract::id($change['event_id']));
        $gate=$deps->entries()->GetJudgingCoordinationService()->lockCategory($tx,$event,AwardsScoresContract::id($change['category_id']));
        $current=$this->lockCategoryState($tx,$gate);
        if ($current!==$lockedState || $gate['generation']!==$change['old_generation']) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        if ($current['category_state']!=='open') { throw new AwardsScoresJudgingConcurrencyException('category_closed'); }
        if ($current['ever_confirmed']) { throw new AwardsScoresJudgingConcurrencyException('participants_locked'); }
        if ($current['submitted_count']>0) { throw new AwardsScoresJudgingConcurrencyException('membership_paused'); }
        $db=cmsms()->GetDb(); $session=$this->module->GetTransactionCoordinator()->lockSession($tx,$gate); $id=(int)$session['session_id'];
        $cards=AwardsScoresContract::rows($db,'SELECT card_id,edit_version,generation FROM '.AwardsScoresContract::table('cards').' WHERE session_id=? ORDER BY card_id FOR UPDATE',[$id]);
        foreach ($cards as $card) {
            if ((int)$card['generation'] !== $gate['generation']) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        }
        if ($change['kind'] === 'admit') {
            if ($change['discard_token'] !== null) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        } else {
            $challenge = $this->invalidate($tx,$gate,$id,$cards,$change);
            if ($challenge !== null) { return $challenge; }
        }
        foreach ($cards as $card) {
            AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('cards').' SET generation=?,edit_version=? WHERE card_id=?',
                [$change['new_generation'],AwardsScoresContract::nextRevision($card['edit_version']),(int)$card['card_id']]);
        }
        AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('categories').' SET generation=? WHERE session_id=?',[$change['new_generation'],$id]);
        return ['contract_version'=>1,'applied'=>true,'operation_id'=>$change['operation_id'],'generation'=>$change['new_generation']];
    }

    private function invalidate(AwardsEventsJudgingTransaction $tx,array $gate,int $sessionId,array $cards,array $change): ?array
    {
        $deps = $this->module->GetDependenciesGateway();
        $participants = $deps->entries()->GetJudgingCoordinationService()->getParticipantsLocked($tx,$gate);
        $entryId = $change['entry_id'];
        if ($participants['generation'] !== $gate['generation'] ||
            (array_column($participants['entries'],'content_revision','entry_id')[$entryId] ?? null) !== $change['old_content_revision']) {
            throw new AwardsScoresJudgingConcurrencyException('stale_version');
        }
        $recipe = $deps->events()->GetJudgingService()->getCategoryRecipe($gate['event_id'],$gate['category_id']);
        $discard = [];
        $versions = [];
        foreach ($cards as $card) {
            $cardId = (int)$card['card_id'];
            $versions[$cardId] = (int)$card['edit_version'];
            $draft = new AwardsScoresDraftCard($card,$recipe,$participants['entries']);
            foreach ($draft->removeEntry($entryId,$change['new_content_revision']) as $feedbackEntry) {
                $discard[] = [$cardId,$feedbackEntry];
            }
        }
        if ($discard || $change['discard_token'] !== null) {
            [$realm,$actorId] = $this->sourceRequester();
            $operation = $change;
            unset($operation['discard_token']);
            $challenge = AwardsScoresDiscardChallenge::check($sessionId,$realm,$actorId,$change['operation_id'],
                ['participant_change',$operation],$gate['generation'],$versions,$discard,$change['discard_token']);
            if ($challenge) {
                return ['contract_version'=>1,'applied'=>false,'code'=>'feedback_confirmation_required','generation'=>$gate['generation']] + $challenge;
            }
        }
        $db = cmsms()->GetDb();
        foreach (['marks','wow'] as $child) {
            $table = AwardsScoresContract::table($child);
            AwardsScoresContract::execute($db,"DELETE FROM $table WHERE session_id=? AND entry_id=?",[$sessionId,$entryId]);
        }
        $feedback = AwardsScoresContract::table('feedback');
        foreach ($discard as [$cardId,$feedbackEntry]) {
            AwardsScoresContract::execute($db,"DELETE FROM $feedback WHERE card_id=? AND entry_id=?",[$cardId,$feedbackEntry]);
        }
        return null;
    }

    /** Entries has already authorised the operation. Bind the challenge to the live request identity. */
    private function sourceRequester(): array
    {
        if ($this->module->IsAdminModuleRequest()) { return ['entries_admin',AwardsScoresContract::id(get_userid(false))]; }
        $api = $this->module->GetDependenciesGateway()->module('MAMS')->get_api();
        if (!$api->LoggedIn()) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        return ['entries_mams',AwardsScoresContract::id($api->LoggedInId())];
    }
}
