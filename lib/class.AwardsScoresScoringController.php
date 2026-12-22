<?php
/** Private CMSMS pages and POST transport for the Scores draft service. */
final class AwardsScoresScoringController
{
    private $module;

    public function __construct(AwardsScores $module) { $this->module = $module; }

    public function run(string $action,$id,array $params,$returnId): void
    {
        header('Cache-Control: private, no-store');
        if ($action === 'autosave_scores') {
            $result = $this->autosave($params);
            header_register_callback(static function () {
                header('Cache-Control: private, no-store');
                header('Pragma: no-cache');
                header('X-Content-Type-Options: nosniff');
            });
            \xt_utils::send_ajax_and_exit($result);
            return;
        }
        try {
            AwardsScoresContract::id($returnId);
            $cardId = AwardsScoresContract::id($params['card_id'] ?? null);
            if ($action === 'save_scores') {
                AwardsScoresContract::requirePostToken();
                $this->module->GetJudgingService()->duringReadyOperation(function () use ($id,$params,$returnId,$cardId) {
                    $this->saveManual($id,$params,$returnId,$cardId);
                });
            } elseif ($action === 'scorecard') {
                $this->summary($id,$params,$returnId,$cardId);
            } else {
                $this->editor($id,$params,$returnId,$cardId);
            }
        } catch (\Throwable $e) {
            [$status,$message] = $this->failure($e);
            if ($status === 503 && $action !== 'save_scores') { $message = 'request_unavailable'; }
            http_response_code($status);
            echo '<p role="alert">'.htmlspecialchars($this->module->Lang($message),ENT_QUOTES,'UTF-8').'</p>';
        }
    }

    private function autosave(array $params): array
    {
        $accepted = false;
        try {
            AwardsScoresContract::requirePostToken();
            $accepted = true;
            $raw = $params['score_patch'] ?? null;
            if (!is_string($raw) || strlen($raw) > 65536) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
            $patch = json_decode($raw,true,12,JSON_THROW_ON_ERROR);
            if (!is_array($patch)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
            // Revisions travel as decimal strings so the browser cannot round a BIGINT.
            if (is_array($patch['marks'] ?? null)) {
                foreach ($patch['marks'] as &$mark) {
                    if (is_array($mark)) { $mark['content_revision'] = AwardsScoresContract::revision($mark['content_revision'] ?? null); }
                }
                unset($mark);
            }
            if (is_array($patch['wow'] ?? null)) {
                $patch['wow']['content_revision'] = AwardsScoresContract::revision($patch['wow']['content_revision'] ?? null);
            }
            $result = $this->module->GetScoringService()->savePatch(AwardsScoresContract::id($params['card_id'] ?? null),$patch,
                AwardsScoresContract::revision($params['edit_version'] ?? null),AwardsScoresContract::revision($params['generation'] ?? null),
                $this->discardToken($params),isset($params['entry_id']) ? AwardsScoresContract::id($params['entry_id']) : null);
            if (array_key_exists('editor_feedback',$result)) {
                $result['feedback_heading'] = $this->feedbackHeading($result['editor_feedback']);
                unset($result['editor_feedback']);
            }
            http_response_code($result['ok'] ? 200 : 409);
            foreach (['edit_version','generation'] as $name) { $result[$name] = (string)$result[$name]; }
        } catch (\Throwable $e) {
            [$status,,$code] = $this->failure($e);
            http_response_code($status);
            $result = ['contract_version'=>1,'ok'=>false,'code'=>$accepted ? $code : 'expired'];
        }
        if ($accepted) { $result['csrf_fields'] = \xt_utils::create_csrf_inputs(); }
        return $result;
    }

    private function discardToken(array $params): ?string
    {
        $value = $params['discard_token'] ?? null;
        if ($value === null || $value === '') { return null; }
        if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/D',$value)) {
            throw new AwardsScoresJudgingValidationException('invalid_request');
        }
        return $value;
    }

    private function saveManual($id,array $params,$returnId,int $cardId): void
    {
        $entryId = AwardsScoresContract::id($params['entry_id'] ?? null);
        $version = AwardsScoresContract::revision($params['edit_version'] ?? null);
        $generation = AwardsScoresContract::revision($params['generation'] ?? null);
        $revision = AwardsScoresContract::revision($params['content_revision'] ?? null);
        $intent = $params['intent'] ?? 'score';
        $patch = [];
        try {
            $discardToken = $this->discardToken($params);
            if ($intent === 'cancel' && $discardToken !== null) {
                $this->editor($id,$params,$returnId,$cardId,'score_discard_cancelled',$params);
                return;
            }
            if (!in_array($intent,['score','wow'],true)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
            $marks = $params['marks'] ?? [];
            if (!is_array($marks) || count($marks) > AwardsScoresScoringService::MAX_ROWS) {
                throw new AwardsScoresJudgingValidationException('invalid_request');
            }
            foreach ($marks as $reference => $value) {
                if (is_string($value)) { $value = preg_replace('/^0+(?=[0-9])/','',$value); }
                $patch['marks'][] = ['entry_id'=>$entryId,'question_reference_id'=>AwardsScoresContract::id($reference),
                    'content_revision'=>$revision,'mark'=>$value === '' ? null : $this->formPoints($value,2147483647)];
            }
            if (array_key_exists('feedback',$params)) { $patch['feedback'] = [['entry_id'=>$entryId,'text'=>$params['feedback']]]; }
            $points = $params['wow_points'] ?? null;
            $clearWow = $intent === 'wow' && $points === '';
            $scoring = $this->module->GetScoringService();
            if ($intent === 'score' || $clearWow) {
                $card = $scoring->getOwnCard($cardId);
                if (!isset($card['entries'][$entryId])) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
                if ($card['edit_version'] !== $version || $card['generation'] !== $generation || $card['entries'][$entryId] !== $revision) {
                    throw new AwardsScoresJudgingConcurrencyException('stale_version');
                }
                if ($clearWow && ($card['wow']['entry_id'] ?? null) !== $entryId) {
                    throw new AwardsScoresJudgingValidationException('invalid_mark');
                }
            }
            if ($intent === 'score') {
                $categoryUrl = $this->url('category',$id,$returnId,['event_id'=>$card['event_id'],'category_id'=>$card['category_id']]);
            } else {
                $patch['wow'] = $clearWow ? null : ['entry_id'=>$entryId,'content_revision'=>$revision,'points'=>$this->formPoints($points,10)];
            }
            $result = $patch ? $scoring->savePatch($cardId,$patch,$version,$generation,$discardToken) : null;
        } catch (\Throwable $e) {
            [$status,$message] = $this->failure($e);
            http_response_code($status);
            $this->editor($id,$params,$returnId,$cardId,$message,$params);
            return;
        }
        if ($result !== null && !$result['ok']) {
            http_response_code(409);
            $this->editor($id,$params,$returnId,$cardId,'score_discard_warning',$params,$result);
            return;
        }
        if ($intent === 'score') {
            // Post/redirect/get returns to the authorised card's category.
            header('Location: '.$categoryUrl,true,303);
            return;
        }
        $this->editor($id,$params,$returnId,$cardId,'score_saved');
    }

    private function formPoints($value,int $maximum): int
    {
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,9})$/D',$value) || (int)$value > $maximum) {
            throw new AwardsScoresJudgingValidationException('invalid_mark');
        }
        return (int)$value;
    }

    private function summary($id,array $params,$returnId,int $cardId): void
    {
        $this->module->GetJudgingService()->duringReadyOperation(function () use ($id,$params,$returnId,$cardId) {
            $card = $this->module->GetScoringService()->getOwnCard($cardId);
            $category = $this->entries()->getJudgingCategory($card['event_id'],$card['category_id']);
            if ($category['generation'] !== $card['generation'] || $category['region_id'] !== $card['region_id'] ||
                array_column($category['entries'],'content_revision','entry_id') !== $card['entries']) {
                throw new AwardsScoresJudgingConcurrencyException('stale_version');
            }
            $scored = array_flip($card['scored_entry_ids']);
            $required = array_flip($card['feedback_required_entry_ids']);
            $missing = array_flip($card['missing_feedback_entry_ids']);
            $pending = array_flip($card['feedback_pending_entry_ids']);
            foreach ($category['entries'] as &$entry) {
                $entryId = $entry['entry_id'];
                $entry['scored'] = isset($scored[$entryId]);
                $entry['score'] = $card['entry_totals'][$entryId] ?? null;
                $entry['requiring_feedback'] = isset($required[$entryId]);
                $entry['missing_feedback'] = isset($missing[$entryId]);
                $entry['feedback_pending'] = isset($pending[$entryId]);
                $entry['feedback_added'] = $card['ranked'] && !$entry['feedback_pending'];
                $entry['wow'] = ($card['wow']['entry_id'] ?? null) === $entryId ? $card['wow']['points'] : null;
                $entry['edit_url'] = $this->url('score_entry',$id,$returnId,['card_id'=>$cardId,'entry_id'=>$entryId]);
            }
            unset($entry);
            $this->render('scorecard',$params,[
                'category'=>$category,'scored_count'=>count($scored),'feedback_missing_count'=>count($missing),
                'ranked'=>$card['ranked'],'has_wow'=>$card['wow'] !== null,
                'category_url'=>$this->url('category',$id,$returnId,['event_id'=>$card['event_id'],'category_id'=>$card['category_id']]),
            ]);
        });
    }

    private function editor($id,array $params,$returnId,int $cardId,string $message='',array $attempt=[],array $challenge=[]): void
    {
        $this->module->GetJudgingService()->duringReadyOperation(function () use ($id,$params,$returnId,$cardId,$message,$attempt,$challenge) {
            $entryId = AwardsScoresContract::id($params['entry_id'] ?? null);
            $card = $this->module->GetScoringService()->getOwnCard($cardId,$entryId);
            $detail = $this->entries()->getJudgingEntry($entryId);
            if ($detail['event_id'] !== $card['event_id'] || $detail['category_id'] !== $card['category_id'] ||
                $detail['generation'] !== $card['generation'] || $detail['content_revision'] !== $card['entries'][$entryId]) {
                throw new AwardsScoresJudgingConcurrencyException('stale_version');
            }
            $stale = $attempt && ((string)$attempt['edit_version'] !== (string)$card['edit_version'] ||
                (string)$attempt['generation'] !== (string)$card['generation'] ||
                (string)$attempt['content_revision'] !== (string)$detail['content_revision']);
            $marks = $card['marks'][$entryId] ?? [];
            $feedback = $card['feedback'][$entryId] ?? '';
            $wow = ($card['wow']['entry_id'] ?? null) === $entryId ? $card['wow']['points'] : '';
            $currentTotal = (int)$wow;
            $intent = ($attempt['intent'] ?? null) === 'wow' ? 'wow' : 'score';
            foreach ($detail['answers'] as &$answer) {
                $ref = $answer['question_reference_id'];
                $answer['mark'] = $this->attemptedText($attempt['marks'][$ref] ?? null,16,(string)($marks[$ref] ?? ''));
                $answer['has_mark'] = $answer['maximum'] > 0 && ctype_digit($answer['mark']) && (int)$answer['mark'] <= $answer['maximum'];
                if ($answer['has_mark']) { $currentTotal += (int)$answer['mark']; }
            }
            unset($answer);
            $selected = $params['template'] ?? '';
            $anchors = ['card_id'=>$cardId,'entry_id'=>$entryId];
            $template = $selected === '' ? [] : ['template'=>$selected];
            $count = $challenge['discard_count'] ?? 0;
            $this->render('score entry',$params,[
                'detail'=>$detail,'actionid'=>$id,'card_id'=>$cardId,
                'edit_version'=>$attempt['edit_version'] ?? $card['edit_version'],
                'generation'=>$attempt['generation'] ?? $card['generation'],
                'content_revision'=>$attempt['content_revision'] ?? $detail['content_revision'],
                'feedback'=>$this->attemptedText($attempt['feedback'] ?? null,4*AwardsScoresScoringService::MAX_TEXT_BYTES,$feedback),
                'feedback_allowed'=>$card['editor_feedback'] !== null,
                'feedback_heading'=>$this->feedbackHeading($card['editor_feedback']),
                'feedback_attempted'=>isset($attempt['feedback']),
                'current_total'=>$currentTotal,'awarded_wow'=>(int)$wow,
                'wow_points'=>$this->attemptedText($attempt['wow_points'] ?? null,16,(string)$wow),'wow_on_entry'=>$wow !== '',
                'challenge'=>$challenge,'intent'=>$intent,'stale'=>$stale || $message === 'score_reload',
                'show_recovery'=>$stale || in_array($message,['score_reload','score_failure'],true),
                'message'=>$message === '' ? '' : $this->module->Lang($message,$count),
                'can_autosave'=>!$attempt,
                'autosave_url'=>$this->url('autosave_scores',$id,$returnId,[]),
                'autosave_csrf'=>!$attempt ? \xt_utils::create_csrf_inputs() : '',
                'form_start'=>$this->module->CreateFormStart($id,'save_scores',$returnId,'post', '',false,'score').\xt_utils::create_csrf_inputs(),
                'form_end'=>$this->module->CreateFormEnd(),
                'editor_url'=>$this->url('score_entry',$id,$returnId,$anchors+$template),
                'summary_url'=>$this->url('category',$id,$returnId,['event_id'=>$card['event_id'],'category_id'=>$card['category_id']]),
                'selected_template'=>$selected,
                'script_url'=>$this->module->GetModuleURLPath().'/js/score-autosave.js?v='.rawurlencode($this->module->GetVersion()),
            ]);
        });
    }

    private function feedbackHeading(?array $placement): string
    {
        if ($placement === null) { return ''; }
        if ($placement['place'] === null) { return $this->module->Lang('feedback_score_heading',$placement['score']); }
        $key = 'feedback_place_'.$placement['place'].($placement['joint'] ? '_joint' : '');
        return $this->module->Lang($key,$placement['score']);
    }

    private function attemptedText($value,int $limit,string $stored): string
    {
        return is_string($value) && strlen($value) <= $limit && preg_match('//u',$value) ? $value : $stored;
    }

    private function failure(\Throwable $e): array
    {
        if ($e instanceof AwardsScoresJudgingAuthorizationException || $e instanceof AwardsEntriesJudgingAuthorizationException) {
            return [403,'score_denied','denied'];
        }
        if ($e instanceof AwardsScoresJudgingConcurrencyException || $e instanceof AwardsEntriesJudgingConcurrencyException) {
            return [409,'score_reload','stale_version'];
        }
        if ($e instanceof AwardsScoresJudgingValidationException || $e instanceof \JsonException) {
            return [400,'score_invalid','invalid_request'];
        }
        return [503,'score_failure','unavailable'];
    }

    private function entries()
    {
        return $this->module->GetDependenciesGateway()->entries()->GetReadOnlyPresentationService();
    }

    private function url(string $action,$id,$returnId,array $params): string
    {
        return html_entity_decode($this->module->CreateLink($id,$action,$returnId,'',$params,'',true),ENT_QUOTES,'UTF-8');
    }

    private function render(string $kind,array $params,array $values): void
    {
        $definition = $this->module->GetTemplateService()->load($params['template'] ?? '',$kind);
        $template = $this->module->CreateSmartyTemplate('cms_template:'.$definition->get_name());
        $template->caching = false;
        foreach ($values+['mod'=>$this->module] as $key=>$value) { $template->assign($key,$value); }
        try { $template->display(); }
        finally { $template->clearAllAssign(); }
    }
}
