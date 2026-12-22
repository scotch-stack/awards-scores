<?php
trait AwardsScoresReason
{
    private $reason;
    public function __construct(string $reason='unavailable',?\Throwable $previous=null) {
        $this->reason=$reason;
        parent::__construct('Awards Scores operation unavailable ('.$reason.').',0,$previous);
    }
    public function getReasonCode(): string { return $this->reason; }
}
