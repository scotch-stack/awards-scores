<?php
/** Private confirmation metadata. Never stores the patch or any feedback text. */
final class AwardsScoresDiscardChallenge
{
    public static function check(
        int $sessionId, string $actorType, int $actorId, ?string $operationId,
        array $change, int $generation, array $versions, array $discard, ?string $token
    ): ?array {
        if ($token === null && !$discard) { return null; }
        $db = cmsms()->GetDb();
        $table = AwardsScoresContract::table('discard_challenges');
        $digest = hash('sha256', json_encode($change, JSON_THROW_ON_ERROR));
        $versions = json_encode($versions, JSON_THROW_ON_ERROR);
        $discardDigest = hash('sha256', json_encode($discard, JSON_THROW_ON_ERROR));
        $now = gmdate('Y-m-d H:i:s');
        if ($token === null) {
            $token = bin2hex(random_bytes(32));
            $operationId = $operationId ?? bin2hex(random_bytes(16));
            AwardsScoresContract::execute($db, "DELETE FROM $table WHERE session_id=? AND expires_at<=?", [$sessionId, $now]);
            AwardsScoresContract::execute($db,
                "INSERT INTO $table (token_hash,operation_id,session_id,actor_type,actor_id,patch_digest,generation,card_versions,discard_set,expires_at,created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                [hash('sha256', $token),$operationId,$sessionId,$actorType,$actorId,$digest,$generation,$versions,$discardDigest,
                    gmdate('Y-m-d H:i:s',time()+600),$now]);
            return ['operation_id'=>$operationId,'discard_token'=>$token,'discard_count'=>count($discard)];
        }
        if (!$discard || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new AwardsScoresJudgingConcurrencyException('stale_version');
        }
        $hash = hash('sha256', $token);
        $row = AwardsScoresContract::rows($db, "SELECT * FROM $table WHERE token_hash=? AND session_id=? FOR UPDATE", [$hash,$sessionId])[0] ?? null;
        if (!$row || $row['consumed_at'] !== null || $row['expires_at'] <= $now || $row['actor_type'] !== $actorType ||
            (int)$row['actor_id'] !== $actorId || ($operationId !== null && $row['operation_id'] !== $operationId) ||
            (string)$row['generation'] !== (string)$generation || $row['card_versions'] !== $versions ||
            !hash_equals($row['patch_digest'], $digest) || !hash_equals($row['discard_set'], $discardDigest)) {
            throw new AwardsScoresJudgingConcurrencyException('stale_version');
        }
        AwardsScoresContract::execute($db, "UPDATE $table SET consumed_at=? WHERE token_hash=?", [$now,$hash]);
        return null;
    }
}
