<?php
require __DIR__.'/support/native.php';
ascCheck($service->getCapabilities()['reason']==='upgrade_required','Absent Scores schema refuses');
$db->fault=static function($sql) { return strpos($sql,'CREATE TABLE '.AwardsScoresContract::table('feedback'))===0; };
ascRefuse(static function() use($db) { AwardsScoresSchema::ensure($db); }); $db->fault=null;
ascCheck(!$service->getCapabilities()['ready'],'Partial DDL is not ready');
try { ascPrepare(); AwardsScoresSchema::assertStorage($db); } catch (Throwable $e) {
    // Useful safe fixture diagnostics: catalogue definitions contain no site data.
    foreach (AwardsScoresSchema::definitions() as $suffix=>$definition) {
        $table=AwardsScoresContract::table($suffix);
        $checks=$db->GetArray("SELECT c.CONSTRAINT_NAME,c.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS c JOIN information_schema.TABLE_CONSTRAINTS t ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=?",[$table]);
        echo $suffix.': '.json_encode($checks)."\n";
    } throw $e;
}
ascCheck($service->getCapabilities()===['contract_version'=>1,'schema_contract'=>'AwardsScores:judging:1','ready'=>true,'reason'=>null],'Real four-owner readiness');
ascCheck(count(AwardsScoresSchema::definitions())===17,'Sixteen relational protocol/business tables plus maintenance');
$writes=count($db->writes); $service->getCapabilities(); ascCheck(count($db->writes)===$writes,'Capabilities never write');
$event=ascEvent(); $session=ascSession($event,str_repeat('a',32)); $assignment=ascAssignment($session); $card=ascCard($session,$assignment);
ascRefuse(static function() use($event) { ascSession($event,str_repeat('b',32)); });
ascRefuse(static function() use($session) { ascAssignment($session); });
ascRefuse(static function() use($session,$assignment) { ascCard($session,$assignment); });
ascRefuse(static function() use($db,$session) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('categories').' SET generation=0 WHERE session_id=?',[$session]); });
ascRefuse(static function() use($db,$assignment) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('assignments')." SET state='declined' WHERE assignment_id=?",[$assignment]); });
ascRefuse(static function() use($db,$card) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('cards')." SET state='returned' WHERE card_id=?",[$card]); });
ascRefuse(static function() use($db,$session) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('categories')." SET state='closed' WHERE session_id=?",[$session]); });
$other=ascSession(ascEvent(),str_repeat('b',32));
ascRefuse(static function() use($other,$assignment) { ascCard($other,$assignment); });
$marks=AwardsScoresContract::table('marks');
$params=[$card,21,$session,$event];
AwardsScoresContract::execute($db,'INSERT INTO '.$marks.' (card_id,entry_id,session_id,event_id,category_id,region_id,question_reference_id,question_scope,question_category_id,question_id,mark,created_at) VALUES (?,?,?,?,4,3,1,\'core\',0,100,0,NOW())',$params);
ascCheck((string)$db->GetOne('SELECT mark FROM '.$marks.' WHERE card_id=?',[$card])==='0','Explicit zero persists');
ascRefuse(static function() use($db,$marks,$params) { AwardsScoresContract::execute($db,'INSERT INTO '.$marks.' (card_id,entry_id,session_id,event_id,category_id,region_id,question_reference_id,question_scope,question_category_id,question_id,mark,created_at) VALUES (?,?,?,?,4,3,1,\'core\',0,100,1,NOW())',$params); });
ascRefuse(static function() use($db,$marks,$card) { AwardsScoresContract::execute($db,'UPDATE '.$marks.' SET mark=-1 WHERE card_id=?',[$card]); });
ascRefuse(static function() use($db,$marks,$card) { AwardsScoresContract::execute($db,'UPDATE '.$marks.' SET question_category_id=4 WHERE card_id=?',[$card]); });
ascRefuse(static function() use($db,$marks,$card) { AwardsScoresContract::execute($db,'UPDATE '.$marks.' SET event_id=999 WHERE card_id=?',[$card]); });
AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('wow').' (card_id,session_id,entry_id,points) VALUES (?,?,21,10)',[$card,$session]);
ascRefuse(static function() use($db,$card,$session) { AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('wow').' (card_id,session_id,entry_id,points) VALUES (?,?,22,1)',[$card,$session]); });
ascRefuse(static function() use($db,$card) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('wow').' SET points=11 WHERE card_id=?',[$card]); });
$before=[]; foreach (array_keys(AwardsScoresSchema::definitions()) as $suffix) { $before[$suffix]=AwardsScoresContract::rows($db,'SELECT * FROM '.AwardsScoresContract::table($suffix)); }
ascPrepare();
foreach ($before as $suffix=>$rows) { ascCheck(AwardsScoresContract::rows($db,'SELECT * FROM '.AwardsScoresContract::table($suffix))===$rows,'Populated retry preserves '.$suffix); }
foreach (['8.0.15','5.7.44','10.5.9-MariaDB','12.0.0-MariaDB','unknown'] as $version) { $db->versionOverride=$version; ascCheck($service->getCapabilities()['reason']==='unsupported_runtime','Runtime refuses '.$version); } $db->versionOverride=null;
$db->fault=static function($sql) { return strpos($sql,'information_schema.COLUMNS')!==false; };
ascCheck($service->getCapabilities()['reason']==='storage_unavailable','Catalogue failure is not ready'); $db->fault=null;
echo 'Stage 08 schema: '.$GLOBALS['aej_checks']." checks passed.\n";
