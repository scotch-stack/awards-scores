<?php
/** CLI-only actual CMSMS driver, isolated owner tables; no installed CMSMS boot.
 * The copied native transport helpers derive from accepted Judges fixtures.
 * MAMS is its real public API over an isolated memory manipulator; Entries,
 * Events, Contacts and Judges facades/storage below are actual owner classes.
 */
require __DIR__.'/native_base.php';
spl_autoload_register(static function($class) use($aejProject) {
    foreach (['AwardsScores','AwardsEntries','AwardsContacts'] as $owner) {
        foreach (['class.','interface.','trait.'] as $kind) {
            $path=$aejProject.'/modules/'.$owner.'/lib/'.$kind.$class.'.php';
            if (is_file($path)) { require_once $path; return; }
        }
    }
});
require $aejProject.'/modules/AwardsEntries/AwardsEntries.module.php';
require $aejProject.'/modules/AwardsContacts/AwardsContacts.module.php';
require $aejProject.'/modules/AwardsEntries/lib/function.schema.php';
require dirname(__DIR__,2).'/AwardsScores.module.php';
$entriesModule=cms_utils::$modules['AwardsEntries']=new AwardsEntries();
$contactsModule=cms_utils::$modules['AwardsContacts']=new AwardsContacts();
$scores=cms_utils::$modules['AwardsScores']=new AwardsScores();
$service=$scores->GetJudgingService(); $coord=$entriesModule->GetJudgingCoordinationService();
$entriesModule->SetPreference('judge_mams_group','awardsJudges');
if (!getenv('AEJ_WORKER_PREFIX')) {
    ajPrepare(); awardsentries_create_schema(); AwardsEntriesResetProtocol::install($db); AwardsEntriesJudgingSchema::install($db);
    $db->Execute('CREATE TABLE '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE.' (contact_id INT PRIMARY KEY,display_name VARCHAR(255) NOT NULL,privacy_state VARCHAR(32) NOT NULL) ENGINE=InnoDB');
    $columns=['contact_id INT PRIMARY KEY'];
    foreach (AwardsContactsJudgingProfileContract::FIELDS as $field) { $columns[]=$field.(in_array($field,['staff_count','trading_region_id'],true)?' INT NULL':' VARCHAR(255) NULL'); }
    $db->Execute('CREATE TABLE '.cms_db_prefix().AwardsContacts::BUSINESS_PROFILES_TABLE.' ('.implode(',',$columns).') ENGINE=InnoDB');
} else { $judges->SetPreference('judge_mams_group','awardsJudges'); $store->groups['awardsJudges']=4; }
function ascCheck($value,string $message): void { aejCheck($value,$message); }
function ascRefuse(callable $work,string $reason='unavailable'): void {
    try { $work(); }
    catch (Throwable $e) {
        ascCheck(method_exists($e,'getReasonCode') && $e->getReasonCode()===$reason,'Expected '.$reason.', got '.get_class($e).': '.$e->getMessage()); return;
    }
    throw new RuntimeException('Expected refusal: '.$reason);
}
function ascPrepare(): void {
    global $scores;
    AwardsScoresSchema::ensure(cmsms()->GetDb()); $scores->GetSettingsService()->initialize();
}
function ascEvent(): int {
    $db=cmsms()->GetDb(); $event=aejEvent();
    $db->Execute('INSERT INTO '.cms_db_prefix().AwardsEvents::CATEGORY_SNAPSHOTS_TABLE.' (event_id,category_id,snapshot_price,created_at) VALUES (?,4,0,?)',[$event,'2026-01-01 00:00:00']);
    $db->Execute('INSERT INTO '.cms_db_prefix().AwardsEvents::QUESTION_REFERENCES_TABLE.' (event_id,question_id,scope,category_id,snapshot_points,created_at) VALUES (?,100,?,0,17,?)',[$event,'core','2026-01-01 00:00:00']);
    return $event;
}
function ascSession(int $event,string $key): int {
    $db=cmsms()->GetDb();
    AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('categories').' (event_id,category_id,region_id,binding_key,created_at) VALUES (?,4,3,?,?)',[$event,$key,'2026-12-11 10:00:00']);
    return (int)$db->Insert_ID();
}
function ascAssignment(int $session,int $judge=1): int {
    $db=cmsms()->GetDb(); AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('assignments').' (session_id,judge_id,created_at) VALUES (?,?,?)',[$session,$judge,'2026-12-11 10:00:00']); return (int)$db->Insert_ID();
}
function ascCard(int $session,int $assignment,int $judge=1): int {
    $db=cmsms()->GetDb(); AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('cards').' (assignment_id,session_id,judge_id,created_at) VALUES (?,?,?,?)',[$assignment,$session,$judge,'2026-12-11 10:00:00']); return (int)$db->Insert_ID();
}
function ascDispatch(): void {
    global $scores;
    CMSMSExt\XTModule::$dispatch=static function($event,$params) use($scores) {
        $owner=$event==='ParticipationProviderRequested'?'AwardsJudges':'AwardsEntries';
        $callback=function() use($owner,$event,$params) { include dirname(__DIR__,2).'/event.'.$owner.'.'.$event.'.php'; };
        $callback->call($scores);
    };
}
