<?php
/** Real per-category invitations. Every mutation joins the Events transaction. */
final class AwardsScoresInvitationService
{
    private $module; private $db;
    public function __construct(AwardsScores $module) { $this->module=$module; $this->db=cmsms()->GetDb(); }
    private function write(string $sql,array $params=[]): void { AwardsScoresContract::execute($this->db,$sql,$params); }
    private function rows(string $sql,array $params=[]): array { return AwardsScoresContract::rows($this->db,$sql,$params); }
    private function reason($reason): string {
        if (!is_string($reason) || trim($reason)==='' || mb_strlen($reason)>2000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$reason)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        return trim($reason);
    }
    private function result(array $a,string $operation,string $state,?int $card): array {
        return ['contract_version'=>1,'operation_id'=>$operation,'assignment_id'=>(int)$a['assignment_id'],
            'session_id'=>(int)$a['session_id'],'judge_id'=>(int)$a['judge_id'],'state'=>$state,'card_id'=>$card];
    }
    private function replay(array $a,AwardsScoresActor $actor,string $operation,string $kind,array $inputs): ?array {
        $rows=$this->rows('SELECT * FROM '.AwardsScoresContract::table('operations').' WHERE operation_id=? FOR UPDATE',[$operation]);
        if (!$rows) { return null; }
        $r=$rows[0]; $digest=hash('sha256',json_encode($inputs,JSON_THROW_ON_ERROR));
        if ((int)$r['session_id']!==(int)$a['session_id'] || $r['actor_type']!==$actor->getRealm() || (int)$r['actor_id']!==$actor->getId() ||
            $r['operation_kind']!==$kind || !hash_equals($r['request_digest'],$digest)) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        $saved=json_decode($r['result_identity'],true);
        if (!is_array($saved) || count($saved)!==3 || (int)$saved[0]!==(int)$a['assignment_id'] || !is_string($saved[1]) ||
            !in_array($saved[1],['pending','accepted','declined','withdrawn','conflicted'],true) || ($saved[2]!==null && !is_int($saved[2]))) { throw new AwardsScoresJudgingStorageException(); }
        return $this->result($a,$operation,$saved[1],$saved[2]);
    }
    private function record(array $a,AwardsScoresActor $actor,string $operation,string $kind,array $inputs,?string $from,string $state,?int $card): array {
        $identity=json_encode([(int)$a['assignment_id'],$state,$card],JSON_THROW_ON_ERROR);
        $this->write('INSERT INTO '.AwardsScoresContract::table('operations').
            ' (operation_id,session_id,actor_type,actor_id,operation_kind,request_digest,result_identity,created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$operation,(int)$a['session_id'],$actor->getRealm(),$actor->getId(),$kind,hash('sha256',json_encode($inputs,JSON_THROW_ON_ERROR)),$identity,gmdate('Y-m-d H:i:s')]);
        $this->write('INSERT INTO '.AwardsScoresContract::table('audit').
            ' (operation_id,session_id,assignment_id,judge_id,actor_type,actor_id,operation_kind,from_state,to_state,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$operation,(int)$a['session_id'],(int)$a['assignment_id'],(int)$a['judge_id'],$actor->getRealm(),$actor->getId(),$kind,$from,$state,gmdate('Y-m-d H:i:s')]);
        return $this->result($a,$operation,$state,$card);
    }
    private function queue(array $a,string $kind): void {
        // The stable key includes the exact assignment, even on later re-invitation.
        // IDs only: no rendered mail, recipient, password, answers or conflict text.
        $this->write('INSERT INTO '.AwardsScoresContract::table('outbox').
            ' (operation_key,session_id,judge_id,message_kind,created_at) VALUES (?,?,?,?,?)',
            [hash('sha256',$kind.':'.$a['assignment_id']),(int)$a['session_id'],(int)$a['judge_id'],$kind,gmdate('Y-m-d H:i:s')]);
    }
    public function inviteJudge($eventId,$categoryId,$judgeId,$operationId,$replacementSlotId=null): array {
        $eventId=AwardsScoresContract::id($eventId); $categoryId=AwardsScoresContract::id($categoryId);
        $judgeId=AwardsScoresContract::id($judgeId); $operationId=AwardsScoresContract::key($operationId);
        // Slot creation/deletion/replacement is Stage 12, never a partial seam.
        if ($replacementSlotId!==null) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        $deps=$this->module->GetDependenciesGateway(); $auth=$this->module->GetAuthorizationService();
        $event=$deps->events()->GetJudgingService()->getEventContext($eventId); $actor=$auth->manager($event);
        return $this->module->GetTransactionCoordinator()->run(function($tx) use($deps,$auth,$actor,$eventId,$categoryId,$judgeId,$operationId) {
            $event=$deps->events()->GetJudgingService()->lockEventContext($tx,$eventId); $auth->same($actor,$auth->manager($event)); $auth->open($event);
            $gate=$deps->entries()->GetJudgingCoordinationService()->lockCategory($tx,$event,$categoryId);
            $choice=$deps->judges()->GetJudgeService()->lockSelectionFact($tx,$event['region_id'],$judgeId);
            AwardsScoresContract::keys($choice,['contract_version','eligible','judge_id','region_id','reason']);
            if ($choice['contract_version']!==1 || !is_bool($choice['eligible']) || $choice['judge_id']!==$judgeId || $choice['region_id']!==$event['region_id'] ||
                ($choice['eligible']?$choice['reason']!==null:!in_array($choice['reason'],['account_unavailable','terms_required','not_available','cross_region_disabled'],true))) {
                throw new AwardsScoresJudgingDependencyException('dependency_unavailable');
            }
            $session=$this->module->GetTransactionCoordinator()->ensureSession($tx,$gate);
            if ($session['state']!=='open') { throw new AwardsScoresJudgingConcurrencyException('category_closed'); }
            $inputs=[$eventId,$categoryId,$judgeId,null];
            $previous=$this->rows('SELECT * FROM '.AwardsScoresContract::table('operations').' WHERE operation_id=?',[$operationId]);
            if ($previous) {
                $saved=json_decode($previous[0]['result_identity'],true);
                $as=$this->rows('SELECT * FROM '.AwardsScoresContract::table('assignments').' WHERE assignment_id=? AND session_id=? FOR UPDATE',[$saved[0] ?? 0,(int)$session['session_id']]);
                if (!$as) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
                return $this->replay($as[0],$actor,$operationId,'invite',$inputs);
            }
            if (($choice['contract_version'] ?? null)!==1 || ($choice['eligible'] ?? null)!==true || ($choice['judge_id'] ?? null)!==$judgeId || ($choice['region_id'] ?? null)!==$event['region_id']) {
                throw new AwardsScoresJudgingAuthorizationException('denied');
            }
            $existing=$this->rows('SELECT assignment_id FROM '.AwardsScoresContract::table('assignments').
                " WHERE session_id=? AND judge_id=? AND (active_slot=1 OR state IN ('conflicted','withdrawn','replaced')) FOR UPDATE",[(int)$session['session_id'],$judgeId]);
            if ($existing) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
            $deps->judges()->GetJudgeService()->registerScoresReference($tx,$judgeId,$session['binding_key']);
            $this->write('INSERT INTO '.AwardsScoresContract::table('assignments').' (session_id,judge_id,created_at) VALUES (?,?,?)',[(int)$session['session_id'],$judgeId,gmdate('Y-m-d H:i:s')]);
            $a=['assignment_id'=>(int)$this->db->Insert_ID(),'session_id'=>(int)$session['session_id'],'judge_id'=>$judgeId];
            $this->queue($a,'category_invitation'); $auth->same($actor,$auth->manager($event));
            return $this->record($a,$actor,$operationId,'invite',$inputs,null,'pending',null);
        });
    }
    public function acceptInvitation($assignmentId,$operationId): array { return $this->respond($assignmentId,$operationId,'accepted'); }
    public function declineInvitation($assignmentId,$operationId): array { return $this->respond($assignmentId,$operationId,'declined'); }
    public function withdrawInvitation($assignmentId,$reason,$operationId): array { return $this->respond($assignmentId,$operationId,'withdrawn',$this->reason($reason)); }
    public function declareConflict($assignmentId,$reason,$operationId): array { return $this->respond($assignmentId,$operationId,'conflicted',$this->reason($reason)); }
    private function respond($assignmentId,$operationId,string $state,?string $reason=null): array {
        $assignmentId=AwardsScoresContract::id($assignmentId); $operationId=AwardsScoresContract::key($operationId);
        $deps=$this->module->GetDependenciesGateway(); $auth=$this->module->GetAuthorizationService();
        $this->module->GetJudgingService()->assertReady();
        // Authenticate before any identifier lookup; output is always bounded.
        if ($state==='withdrawn') {
            $actor=$this->module->IsAdminModuleRequest() ? $this->module->GetActorResolver()->resolveCentralAdmin() : $this->module->GetActorResolver()->resolveRegionalOwner();
        } else { [$actor]=$auth->judge(); }
        $rows=$this->rows('SELECT a.*,s.event_id,s.category_id FROM '.AwardsScoresContract::table('assignments').' a JOIN '.AwardsScoresContract::table('categories').' s ON s.session_id=a.session_id WHERE a.assignment_id=?',[$assignmentId]);
        if (count($rows)!==1) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        $anchor=$rows[0];
        return $this->module->GetTransactionCoordinator()->run(function($tx) use($deps,$auth,$actor,$anchor,$assignmentId,$operationId,$state,$reason) {
            $event=$deps->events()->GetJudgingService()->lockEventContext($tx,(int)$anchor['event_id']); $auth->open($event);
            if ($state==='withdrawn') { $auth->same($actor,$auth->manager($event)); }
            else { [$current]=$auth->judge(); $auth->same($actor,$current); if ($actor->getJudgeId()!==(int)$anchor['judge_id']) { throw new AwardsScoresJudgingAuthorizationException('denied'); } }
            $gate=$deps->entries()->GetJudgingCoordinationService()->lockCategory($tx,$event,(int)$anchor['category_id']);
            $eligibility=$deps->judges()->GetJudgeService()->lockEligibility($tx,(int)$anchor['judge_id']);
            if ($state!=='withdrawn' && ($eligibility['account_eligible']!==true || $eligibility['terms_accepted']!==true || $eligibility['mams_user_id']!==$actor->getId())) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
            $session=$this->module->GetTransactionCoordinator()->lockSession($tx,$gate);
            $a=$this->rows('SELECT * FROM '.AwardsScoresContract::table('assignments').' WHERE assignment_id=? AND session_id=? FOR UPDATE',[$assignmentId,(int)$session['session_id']])[0] ?? null;
            if (!$a || (int)$a['judge_id']!==(int)$anchor['judge_id']) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
            $inputs=[$assignmentId,$reason]; $replay=$this->replay($a,$actor,$operationId,$state,$inputs); if ($replay) { return $replay; }
            if ($session['state']!=='open') { throw new AwardsScoresJudgingConcurrencyException('category_closed'); }
            if ($state==='conflicted') {
                // Conflict review belongs with the accessible entrant list,
                // after acceptance and the Event's normal entry closing time.
                if ($a['state']!=='accepted') { throw new AwardsScoresJudgingAuthorizationException('denied'); }
                $auth->readable($event);
            } elseif ($a['state']!=='pending') { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
            $cards=$this->rows('SELECT * FROM '.AwardsScoresContract::table('cards').' WHERE assignment_id=? FOR UPDATE',[$assignmentId]);
            // Initial conflict only. Late conflict/deletion remains Stage 12.
            if ($state==='conflicted' && $cards) {
                if ($cards[0]['state']!=='draft') { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
                foreach (['marks','wow','feedback'] as $child) { if ($this->rows('SELECT card_id FROM '.AwardsScoresContract::table($child).' WHERE card_id=? LIMIT 1',[(int)$cards[0]['card_id']])) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); } }
            }
            $card=null; $now=gmdate('Y-m-d H:i:s');
            if ($state==='accepted') {
                if ($auth->excluded((int)$session['session_id'],(int)$a['judge_id']) || $cards) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
                $this->write('INSERT INTO '.AwardsScoresContract::table('cards').' (assignment_id,session_id,judge_id,generation,created_at) VALUES (?,?,?,?,?)',[$assignmentId,(int)$session['session_id'],(int)$a['judge_id'],(int)$session['generation'],$now]); $card=(int)$this->db->Insert_ID();
                $this->write('UPDATE '.AwardsScoresContract::table('assignments')." SET state='accepted',accepted_at=? WHERE assignment_id=?",[$now,$assignmentId]);
            } else {
                $this->write('UPDATE '.AwardsScoresContract::table('assignments').' SET state=?,active_slot=NULL,ended_at=? WHERE assignment_id=?',[$state,$now,$assignmentId]);
                if ($state==='conflicted') { $this->queue($a,'initial_conflict'); }
            }
            // A resolved invitation must not become an obsolete invitation
            // email when Stage 14 later enables dispatch.
            $this->write('UPDATE '.AwardsScoresContract::table('outbox')." SET state='suppressed' WHERE operation_key=? AND state IN ('pending','retry')",[hash('sha256','category_invitation:'.$assignmentId)]);
            $this->module->GetActorResolver()->revalidate($actor);
            return $this->record($a,$actor,$operationId,$state,$inputs,$a['state'],$state,$card);
        });
    }
}
