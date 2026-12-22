<?php
/** Private draft scoring. The requester is resolved afresh for every public call. */
final class AwardsScoresScoringService
{
    public const MAX_ROWS = 512;
    public const MAX_TEXT_BYTES = 8000;
    private $module;
    private $db;

    public function __construct(AwardsScores $module)
    {
        $this->module = $module;
        $this->db = cmsms()->GetDb();
    }

    public function getOwnCard(int $cardId, ?int $editorEntryId=null): array
    {
        return $this->withOwnDraft($cardId, static function ($actor,$card,$gate,$draft) use ($editorEntryId) {
            if ($editorEntryId !== null && !isset($draft->entries[$editorEntryId])) {
                throw new AwardsScoresJudgingAuthorizationException('denied');
            }
            return ['contract_version'=>1,'card_id'=>(int)$card['card_id'],'event_id'=>$gate['event_id'],'category_id'=>$gate['category_id'],
                'region_id'=>$gate['region_id'],'generation'=>$gate['generation'],'edit_version'=>(int)$card['edit_version'],
                'entries'=>$draft->entries,'marks'=>$draft->marks,'wow'=>$draft->wow,'feedback'=>$draft->feedback] + $draft->summary(true,$editorEntryId);
        });
    }

    /** Own-card progress and completed totals. Individual marks and comment text stay on the card. */
    public function getOwnProgress(int $cardId): array
    {
        return $this->withOwnDraft($cardId, static function ($actor,$card,$gate,$draft) {
            $summary = $draft->summary(true);
            return ['event_id'=>$gate['event_id'],'category_id'=>$gate['category_id'],'region_id'=>$gate['region_id'],
                'generation'=>$gate['generation'],'entry_count'=>count($draft->entries),
                'scored_entry_ids'=>$summary['scored_entry_ids'],
                'entry_totals'=>$summary['entry_totals'],
                'missing_feedback_entry_ids'=>$summary['missing_feedback_entry_ids'],
                'feedback_required_entry_ids'=>$summary['feedback_required_entry_ids'],
                'feedback_pending_entry_ids'=>$summary['feedback_pending_entry_ids'],
                'feedback_added_entry_ids'=>$summary['ranked']
                    ? array_values(array_diff($summary['scored_entry_ids'],$summary['feedback_pending_entry_ids'])) : [],
                'ranked'=>$summary['ranked'],'wow_entry_id'=>$draft->wow['entry_id'] ?? null,
                'wow_points'=>$draft->wow['points'] ?? null];
        });
    }

    public function savePatch(int $cardId, array $patch, int $expectedVersion, int $generation, ?string $discardToken=null, ?int $editorEntryId=null): array
    {
        AwardsScoresContract::revision($expectedVersion);
        AwardsScoresContract::revision($generation);
        $patch = $this->normalizePatch($patch);
        return $this->withOwnDraft($cardId, function ($actor,$card,$gate,$current) use ($patch,$expectedVersion,$generation,$discardToken,$editorEntryId) {
            if ($discardToken !== null || (int)$card['edit_version'] !== $expectedVersion || $gate['generation'] !== $generation) {
                throw new AwardsScoresJudgingConcurrencyException('stale_version');
            }
            if ($editorEntryId !== null && !isset($current->entries[$editorEntryId])) {
                throw new AwardsScoresJudgingAuthorizationException('denied');
            }
            $next = clone $current;
            foreach ($patch['marks'] ?? [] as $item) {
                $this->requireCurrent($current, $item);
                $entry = $item['entry_id'];
                $reference = $item['question_reference_id'];
                $mark = $item['mark'];
                if (!isset($current->questions[$reference]) || ($mark !== null && $mark > $current->questions[$reference]['snapshot_points'])) {
                    throw new AwardsScoresJudgingValidationException('invalid_mark');
                }
                if ($mark === null) { unset($next->marks[$entry][$reference]); }
                else { $next->marks[$entry][$reference] = $mark; }
            }
            if (array_key_exists('wow', $patch)) {
                if ($patch['wow'] !== null) { $this->requireCurrent($current, $patch['wow']); }
                $next->wow = $patch['wow'];
            }
            $summary = $next->summary();
            foreach ($patch['feedback'] ?? [] as $item) {
                $entry = $item['entry_id'];
                if (!isset($next->entries[$entry])) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
                if ($item['text'] === ($current->feedback[$entry] ?? '')) { continue; }
                if (!$summary['ranked']) {
                    throw new AwardsScoresJudgingValidationException('feedback_unavailable');
                }
                if ($item['text'] === '') { unset($next->feedback[$entry]); }
                else { $next->feedback[$entry] = $item['text']; }
            }
            $id = (int)$card['card_id'];
            $this->writeChanges($card,$gate,$patch,$current,$next);
            $newVersion = AwardsScoresContract::nextRevision($expectedVersion);
            $cards = AwardsScoresContract::table('cards');
            AwardsScoresContract::execute($this->db, "UPDATE $cards SET edit_version=? WHERE card_id=? AND edit_version=?", [$newVersion,$id,$expectedVersion]);
            if ((int)$this->db->Affected_Rows() !== 1) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
            $summary = $next->summary(false,$editorEntryId);
            $result = ['contract_version'=>1,'ok'=>true,'edit_version'=>$newVersion,'generation'=>$generation,
                'scored_entry_count'=>count($summary['scored_entry_ids']),'entry_count'=>count($next->entries),
                'wow_allocated'=>$next->wow !== null,'feedback_required_entry_ids'=>$summary['feedback_required_entry_ids'],'complete'=>$summary['complete']];
            if ($editorEntryId !== null) { $result['editor_feedback'] = $summary['editor_feedback']; }
            return $result;
        });
    }

    private function withOwnDraft(int $cardId, callable $work): array
    {
        AwardsScoresContract::id($cardId);
        return $this->module->GetJudgingService()->duringReadyOperation(function () use ($cardId,$work) {
            $auth = $this->module->GetAuthorizationService();
            [$actor] = $auth->judge();
            $cards = AwardsScoresContract::table('cards');
            $categories = AwardsScoresContract::table('categories');
            $anchor = AwardsScoresContract::rows($this->db,
                "SELECT s.event_id,s.category_id FROM $cards c JOIN $categories s ON s.session_id=c.session_id WHERE c.card_id=? AND c.judge_id=?",
                [$cardId,$actor->getJudgeId()])[0] ?? null;
            if (!$anchor) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
            $deps = $this->module->GetDependenciesGateway();
            $events = $deps->events()->GetJudgingService();
            $entries = $deps->entries()->GetJudgingCoordinationService();
            $transactions = $this->module->GetTransactionCoordinator();
            return $transactions->run(function ($tx) use ($work,$cardId,$actor,$anchor,$auth,$cards,$deps,$events,$entries,$transactions) {
                $event = $events->lockEventContext($tx,(int)$anchor['event_id']);
                $auth->readable($event);
                $gate = $entries->lockCategory($tx,$event,(int)$anchor['category_id']);
                $eligibility = $deps->judges()->GetJudgeService()->lockEligibility($tx,$actor->getJudgeId());
                if ($eligibility['account_eligible'] !== true || $eligibility['terms_accepted'] !== true || $eligibility['mams_user_id'] !== $actor->getId()) {
                    throw new AwardsScoresJudgingAuthorizationException('denied');
                }
                $session = $transactions->lockSession($tx,$gate);
                $sessionId = (int)$session['session_id'];
                $assignments = AwardsScoresContract::table('assignments');
                $assignment = AwardsScoresContract::rows($this->db,
                    "SELECT assignment_id FROM $assignments WHERE session_id=? AND judge_id=? AND state='accepted' AND active_slot=1 FOR UPDATE",
                    [$sessionId,$actor->getJudgeId()])[0] ?? null;
                if (!$assignment || $session['state'] !== 'open' || $auth->excluded($sessionId,$actor->getJudgeId())) {
                    throw new AwardsScoresJudgingAuthorizationException('denied');
                }
                $card = AwardsScoresContract::rows($this->db,
                    "SELECT * FROM $cards WHERE card_id=? AND assignment_id=? AND session_id=? AND judge_id=? AND state='draft' FOR UPDATE",
                    [$cardId,(int)$assignment['assignment_id'],$sessionId,$actor->getJudgeId()])[0] ?? null;
                if (!$card) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
                $participants = $entries->getParticipantsLocked($tx,$gate);
                $recipe = $events->getCategoryRecipe($gate['event_id'],$gate['category_id']);
                if ((int)$card['generation'] !== $gate['generation'] || $participants['generation'] !== $gate['generation'] || $recipe['event'] !== $event) {
                    throw new AwardsScoresJudgingConcurrencyException('stale_version');
                }
                $result = $work($actor,$card,$gate,new AwardsScoresDraftCard($card,$recipe,$participants['entries']));
                [$currentActor] = $auth->judge();
                $auth->same($actor,$currentActor);
                return $result;
            });
        });
    }

    private function normalizePatch(array $patch): array
    {
        if (!$patch || array_diff(array_keys($patch), ['marks','wow','feedback'])) {
            throw new AwardsScoresJudgingValidationException('invalid_request');
        }
        $result = [];
        foreach (['marks','feedback'] as $kind) {
            if (!array_key_exists($kind,$patch)) { continue; }
            $list = $patch[$kind];
            if (!is_array($list) || !$list || count($list) > self::MAX_ROWS || $list !== array_values($list)) {
                throw new AwardsScoresJudgingValidationException('invalid_request');
            }
            $items = [];
            foreach ($list as $item) {
                if (!is_array($item) || !is_int($item['entry_id'] ?? null)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
                $entry = AwardsScoresContract::id($item['entry_id']);
                if ($kind === 'marks') {
                    AwardsScoresContract::keys($item,['entry_id','question_reference_id','content_revision','mark']);
                    $reference = $this->integer($item['question_reference_id'],1,2147483647);
                    $revision = $this->integer($item['content_revision'],1,PHP_INT_MAX);
                    $mark = $item['mark'] === null ? null : $this->integer($item['mark'],0,2147483647);
                    $key = $entry.':'.$reference;
                    $value = ['entry_id'=>$entry,'question_reference_id'=>$reference,'content_revision'=>$revision,'mark'=>$mark];
                } else {
                    AwardsScoresContract::keys($item,['entry_id','text']);
                    if (!is_string($item['text']) || strlen($item['text']) > self::MAX_TEXT_BYTES ||
                        !preg_match('//u',$item['text']) || strpos($item['text'],"\0") !== false) {
                        throw new AwardsScoresJudgingValidationException('invalid_feedback');
                    }
                    $key = $entry;
                    $text = str_replace(["\r\n","\r"],"\n",$item['text']);
                    $value = ['entry_id'=>$entry,'text'=>preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u','',$text)];
                }
                if (isset($items[$key])) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
                $items[$key] = $value;
            }
            ksort($items,SORT_STRING);
            $result[$kind] = array_values($items);
        }
        if (array_key_exists('wow',$patch)) {
            $item = $patch['wow'];
            if ($item !== null) {
                if (!is_array($item)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
                AwardsScoresContract::keys($item,['entry_id','content_revision','points']);
                $item = ['entry_id'=>$this->integer($item['entry_id'],1,2147483647),
                    'content_revision'=>$this->integer($item['content_revision'],1,PHP_INT_MAX),'points'=>$this->integer($item['points'],1,10)];
            }
            $result['wow'] = $item;
        }
        return $result;
    }

    private function integer($value, int $minimum, int $maximum): int
    {
        if (!is_int($value) || $value < $minimum || $value > $maximum) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        return $value;
    }

    private function requireCurrent(AwardsScoresDraftCard $card, array $item): void
    {
        $entry = $item['entry_id'];
        if (!isset($card->entries[$entry])) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        if ($card->entries[$entry] !== $item['content_revision']) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
    }

    private function writeChanges(array $card,array $gate,array $patch,AwardsScoresDraftCard $old,AwardsScoresDraftCard $new): void
    {
        $id = (int)$card['card_id'];
        $session = (int)$card['session_id'];
        $now = gmdate('Y-m-d H:i:s');
        $marks = AwardsScoresContract::table('marks');
        foreach ($patch['marks'] ?? [] as $item) {
            $entry = $item['entry_id'];
            $ref = $item['question_reference_id'];
            $mark = $item['mark'];
            if (($old->marks[$entry][$ref] ?? null) === $mark) { continue; }
            if ($mark === null) {
                AwardsScoresContract::execute($this->db, "DELETE FROM $marks WHERE card_id=? AND entry_id=? AND question_reference_id=?", [$id,$entry,$ref]);
                continue;
            }
            $question = $old->questions[$ref];
            AwardsScoresContract::execute($this->db,
                "INSERT INTO $marks (card_id,entry_id,session_id,event_id,category_id,region_id,question_reference_id,question_scope,question_category_id,question_id,content_revision,mark,created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE mark=?",
                [$id,$entry,$session,$gate['event_id'],$gate['category_id'],$gate['region_id'],$ref,$question['scope'],$question['category_id'],
                    $question['question_id'],$item['content_revision'],$mark,$now,$mark]);
        }
        if ($old->wow !== $new->wow) {
            $wow = AwardsScoresContract::table('wow');
            if ($new->wow === null) { AwardsScoresContract::execute($this->db, "DELETE FROM $wow WHERE card_id=?", [$id]); }
            else {
                $item = $new->wow;
                AwardsScoresContract::execute($this->db,
                    "INSERT INTO $wow (card_id,session_id,entry_id,content_revision,points) VALUES (?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE entry_id=?,content_revision=?,points=?",
                    [$id,$session,$item['entry_id'],$item['content_revision'],$item['points'],$item['entry_id'],$item['content_revision'],$item['points']]);
            }
        }
        $feedback = AwardsScoresContract::table('feedback');
        foreach (array_diff_key($old->feedback,$new->feedback) as $entry => $text) {
            AwardsScoresContract::execute($this->db, "DELETE FROM $feedback WHERE card_id=? AND entry_id=?", [$id,$entry]);
        }
        foreach ($new->feedback as $entry => $text) {
            if (($old->feedback[$entry] ?? null) === $text) { continue; }
            AwardsScoresContract::execute($this->db,
                "INSERT INTO $feedback (card_id,entry_id,session_id,current_text,modified_at) VALUES (?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE current_text=?,modified_at=?,moderation_state='pending',moderation_actor_type=NULL,moderation_actor_id=NULL,moderated_at=NULL",
                [$id,$entry,$session,$text,$now,$text,$now]);
        }
    }
}
