<?php
/** Scores-owned data for one draft and the exact locked category recipe/roster. */
final class AwardsScoresDraftCard
{
    public $entries = [];
    public $questions = [];
    public $marks = [];
    public $wow;
    public $feedback = [];

    public function __construct(array $card, array $recipe, array $participants)
    {
        $db = cmsms()->GetDb();
        $id = (int)$card['card_id'];
        foreach ($participants as $entry) {
            $this->entries[$entry['entry_id']] = $entry['content_revision'];
        }
        foreach ($recipe['questions'] as $question) {
            if ($question['snapshot_points'] > 0) { $this->questions[$question['reference_id']] = $question; }
        }
        $marks = AwardsScoresContract::table('marks');
        foreach (AwardsScoresContract::rows($db, "SELECT * FROM $marks WHERE card_id=? ORDER BY entry_id,question_reference_id FOR UPDATE", [$id]) as $row) {
            $entry = (int)$row['entry_id'];
            $ref = (int)$row['question_reference_id'];
            $question = $this->questions[$ref] ?? null;
            $mark = (int)$row['mark'];
            if (!$question || !$this->matchesRevision($row) || $row['question_scope'] !== $question['scope'] ||
                (int)$row['question_id'] !== $question['question_id'] || (int)$row['question_category_id'] !== $question['category_id'] ||
                $mark < 0 || $mark > $question['snapshot_points']) { throw new AwardsScoresJudgingStorageException(); }
            $this->marks[$entry][$ref] = $mark;
        }
        $wow = AwardsScoresContract::table('wow');
        $row = AwardsScoresContract::rows($db, "SELECT * FROM $wow WHERE card_id=? FOR UPDATE", [$id])[0] ?? null;
        if ($row) {
            if (!$this->matchesRevision($row) || (int)$row['points'] < 1 || (int)$row['points'] > 10) {
                throw new AwardsScoresJudgingStorageException();
            }
            $this->wow = ['entry_id'=>(int)$row['entry_id'],'content_revision'=>(int)$row['content_revision'],'points'=>(int)$row['points']];
        }
        $feedback = AwardsScoresContract::table('feedback');
        foreach (AwardsScoresContract::rows($db, "SELECT entry_id,current_text FROM $feedback WHERE card_id=? ORDER BY entry_id FOR UPDATE", [$id]) as $row) {
            if (!isset($this->entries[(int)$row['entry_id']])) { throw new AwardsScoresJudgingStorageException(); }
            $this->feedback[(int)$row['entry_id']] = $row['current_text'];
        }
    }

    private function matchesRevision(array $row): bool
    {
        return ($this->entries[(int)$row['entry_id']] ?? null) === (int)$row['content_revision'];
    }

    private static function add(int $total, int $points): int
    {
        if ($points > PHP_INT_MAX - $total) { throw new AwardsScoresJudgingStorageException(); }
        return $total + $points;
    }

    public function summary(bool $includeTotals = false, ?int $editorEntryId = null): array
    {
        $totals = [];
        foreach ($this->entries as $entry => $revision) {
            $marks = $this->marks[$entry] ?? [];
            if (count($marks) !== count($this->questions)) { continue; }
            $total = 0;
            foreach ($marks as $mark) { $total = self::add($total, $mark); }
            $totals[$entry] = self::add($total, ($this->wow['entry_id'] ?? null) === $entry ? $this->wow['points'] : 0);
        }
        $ranked = $this->wow !== null && $this->entries && count($totals) === count($this->entries);
        $required = [];
        $levels = [];
        if ($ranked) {
            arsort($totals, SORT_REGULAR);
            $levels = array_slice(array_values(array_unique($totals, SORT_REGULAR)), 0, 3);
            foreach ($totals as $entry => $total) {
                if (in_array($total, $levels, true)) { $required[] = $entry; }
            }
        }
        $pending = $ranked ? array_values(array_filter(array_keys($totals), function ($entry) {
            return trim($this->feedback[$entry] ?? '') === '';
        })) : [];
        $missing = array_values(array_intersect($required, $pending));
        $summary = ['scored_entry_ids'=>array_keys($totals),'feedback_required_entry_ids'=>$required,'missing_feedback_entry_ids'=>$missing,
            'feedback_pending_entry_ids'=>$pending,
            'ranked'=>$ranked,'complete'=>$ranked && !$missing];
        if ($includeTotals) { $summary['entry_totals'] = $totals; }
        if ($editorEntryId !== null) {
            $summary['editor_feedback'] = null;
            if ($ranked && isset($totals[$editorEntryId])) {
                $score = $totals[$editorEntryId];
                $place = array_search($score,$levels,true);
                $summary['editor_feedback'] = [
                    'place'=>$place === false ? null : $place+1,
                    'joint'=>$place !== false && count(array_keys($totals,$score,true)) > 1,
                    'score'=>$score
                ];
            }
        }
        return $summary;
    }

    /** Simulate the synchronous source change before applying any write. */
    public function removeEntry(int $entryId, ?int $revision): array
    {
        $hasFeedback = isset($this->feedback[$entryId]);
        unset($this->entries[$entryId], $this->marks[$entryId], $this->feedback[$entryId]);
        if ($revision !== null) { $this->entries[$entryId] = $revision; }
        if (($this->wow['entry_id'] ?? null) === $entryId) { $this->wow = null; }
        return $hasFeedback ? [$entryId] : [];
    }
}
