<?php
/** A captured identity is never authority; revalidation resolves the real session. */
final class AwardsScoresActor
{
    private $realm; private $id; private $regionId; private $judgeId;
    public function __construct(string $realm,int $id,?int $regionId=null,?int $judgeId=null) {
        $this->realm=$realm; $this->id=$id; $this->regionId=$regionId; $this->judgeId=$judgeId;
    }
    public function getRealm(): string { return $this->realm; }
    public function getId(): int { return $this->id; }
    public function getRegionId(): ?int { return $this->regionId; }
    public function getJudgeId(): ?int { return $this->judgeId; }
    public function same(self $other): bool { return $this->realm===$other->realm && $this->id===$other->id && $this->regionId===$other->regionId && $this->judgeId===$other->judgeId; }
}
