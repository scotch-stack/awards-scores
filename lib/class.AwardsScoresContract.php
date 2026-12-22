<?php
/** Internal validation/storage helpers; not a dependent data API. */
final class AwardsScoresContract
{
    public static function id($value): int {
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D',$value) && strlen($value)<=10 &&
            (strlen($value)<10 || strcmp($value,'2147483647')<=0)) { $value=(int)$value; }
        if (!is_int($value) || $value<1 || $value>2147483647) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        return $value;
    }
    public static function revision($value): int {
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D',$value) &&
            (strlen($value)<19 || (strlen($value)===19 && strcmp($value,(string)PHP_INT_MAX)<=0))) { $value=(int)$value; }
        if (!is_int($value) || $value<1) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        return $value;
    }
    public static function nextRevision($value): int {
        $value=self::revision($value);
        if ($value===PHP_INT_MAX) { throw new AwardsScoresJudgingConcurrencyException('stale_version'); }
        return $value+1;
    }
    public static function key($value): string {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{32}$/D',$value)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        return $value;
    }
    public static function keys(array $value,array $keys): void {
        $actual=array_keys($value); sort($actual); sort($keys);
        if ($actual!==$keys) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
    }
    public static function table(string $suffix): string {
        if (!array_key_exists($suffix,AwardsScoresSchema::definitions())) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        $name=cms_db_prefix().'module_awardsscores_'.$suffix;
        if (!preg_match('/^[A-Za-z0-9_]+$/D',$name)) { throw new AwardsScoresJudgingStorageException(); }
        return $name;
    }
    public static function rows($db,string $sql,array $params=[]): array {
        try { $rows=$db->GetArray($sql,$params); }
        catch (\Throwable $e) { throw new AwardsScoresJudgingStorageException('unavailable',$e); }
        if (!is_array($rows) || $db->ErrorNo()) { throw new AwardsScoresJudgingStorageException(); }
        return $rows;
    }
    public static function execute($db,string $sql,array $params=[]): void {
        try { $result=$db->Execute($sql,$params); }
        catch (\Throwable $e) { throw new AwardsScoresJudgingStorageException('unavailable',$e); }
        if ($result===false || $result===null || $db->ErrorNo()) { throw new AwardsScoresJudgingStorageException(); }
    }
    /** A callback failure can be reclassified once the runner rolls back. */
    public static function isWriteConflict(\Throwable $error): bool {
        for ($cause=$error;$cause;$cause=$cause->getPrevious()) {
            if (in_array((int)$cause->getCode(),[1020,1062,1205,1213],true)) { return true; }
        }
        return false;
    }
    public static function requirePostToken(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        $name=$_POST['xt_csrf_name'] ?? null; $token=$_POST['xt_csrf_token'] ?? null;
        if (!is_string($name) || !is_string($token) || !preg_match('/^[a-fA-F0-9]{32}$/D',$name)) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        $key='xt_csrf_'.$name; $saved=$_SESSION[$key] ?? null; unset($_SESSION[$key]);
        if (!is_string($saved) || $token==='' || !hash_equals($saved,$token)) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
    }
}
