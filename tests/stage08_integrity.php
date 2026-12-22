<?php
require __DIR__.'/support/native.php'; ascPrepare();
$event=ascEvent(); $session=ascSession($event,str_repeat('e',32)); $assignment=ascAssignment($session); $card=ascCard($session,$assignment);
foreach (['categories'=>['state'=>['bad'],'ever_confirmed'=>[-1,2]],'assignments'=>['state'=>['bad'],'active_slot'=>[0,2,null]],
    'cards'=>['state'=>['bad','returned'],'edit_version'=>[0,-1],'generation'=>[0,-1]]] as $table=>$columns) {
    foreach($columns as$column=>$values) { foreach($values as$value) { ascRefuse(static function() use($db,$table,$column,$value) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table($table).' SET '.$column.'=?',[$value]); }); } }
}
AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('participants').' (session_id,entry_id,created_at) VALUES (?,21,NOW())',[$session]);
AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('results').' (session_id,entry_id,criteria_total,wow_total,total,score_rank,created_at) VALUES (?,21,17,3,20,1,NOW())',[$session]);
ascRefuse(static function() use($db,$session) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('results').' SET total=19 WHERE session_id=?',[$session]); });
ascRefuse(static function() use($db,$session) { AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('results').' (session_id,entry_id,criteria_total,wow_total,total,score_rank,created_at) VALUES (?,22,17,3,20,1,NOW())',[$session]); });
AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('placements').' (session_id,entry_id,place,created_at) VALUES (?,21,1,NOW())',[$session]);
ascRefuse(static function() use($db,$session) { AwardsScoresContract::execute($db,'UPDATE '.AwardsScoresContract::table('placements').' SET place=4 WHERE session_id=?',[$session]); });
$op=str_repeat('f',32);
AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('operations').' (operation_id,session_id,actor_type,actor_id,operation_kind,request_digest,created_at) VALUES (?,?,\'central_admin\',7,\'fixture\',?,NOW())',[$op,$session,str_repeat('a',64)]);
ascRefuse(static function() use($db,$session,$op) { AwardsScoresContract::execute($db,'INSERT INTO '.AwardsScoresContract::table('operations').' (operation_id,session_id,actor_type,actor_id,operation_kind,request_digest,created_at) VALUES (?,?,\'central_admin\',7,\'fixture\',?,NOW())',[$op,$session,str_repeat('b',64)]); });
$outbox=AwardsScoresContract::table('outbox');
AwardsScoresContract::execute($db,'INSERT INTO '.$outbox.' (operation_key,session_id,message_kind,created_at) VALUES (?, ?,\'fixture\',NOW())',[str_repeat('a',64),$session]);
ascRefuse(static function() use($db,$outbox,$session) { AwardsScoresContract::execute($db,'INSERT INTO '.$outbox.' (operation_key,session_id,message_kind,created_at) VALUES (?, ?,\'fixture\',NOW())',[str_repeat('a',64),$session]); });
foreach(['state'=>'bad','attempts'=>-1,'milestone'=>'bad','deadline_revision'=>0] as$column=>$value) { ascRefuse(static function() use($db,$outbox,$column,$value) { AwardsScoresContract::execute($db,'UPDATE '.$outbox.' SET '.$column.'=?',[$value]); }); }
ascRefuse(static function() use($db) { AwardsScoresContract::rows($db,'SELECT * FROM '.cms_db_prefix().AwardsEntries::ENTRIES_TABLE); });
ascRefuse(static function() use($db) { AwardsScoresContract::execute($db,'DELETE FROM '.cms_db_prefix().AwardsEvents::EVENTS_TABLE); });
$db->Execute('SET SESSION check_constraint_checks=OFF');
ascCheck($service->getCapabilities()['reason']==='unsupported_runtime','Disabled database checks cannot advertise integrity'); $db->Execute('SET SESSION check_constraint_checks=ON');
// Driver formatting is harmless; precedence or literal changes are not.
$normalizer=new ReflectionMethod(AwardsScoresSchema::class,'normalizeCheck');
ascCheck($normalizer->invoke(null,"(state='open' AND generation>0) OR state='closed'")===$normalizer->invoke(null,"`state` = 'open' and (`generation` > 0) or (`state`='closed')"),'CHECK comparison tolerates redundant parentheses');
ascCheck($normalizer->invoke(null,"(state='open' OR state='closed') AND generation>0")!==$normalizer->invoke(null,"state='open' OR (state='closed' AND generation>0)"),'CHECK comparison retains precedence');
ascCheck($normalizer->invoke(null,"state='OPEN'")!==$normalizer->invoke(null,"state='open'"),'CHECK comparison retains literal case');
// Required missing constraint is safely retryable; incompatible data types refuse.
$table=AwardsScoresContract::table('cards'); $checks=$db->GetArray("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_TYPE='CHECK'",[$table]);
$db->Execute('ALTER TABLE '.$table.' DROP CONSTRAINT `'.$checks[0]['CONSTRAINT_NAME'].'`');
ascCheck($service->getCapabilities()['reason']==='upgrade_required','Missing CHECK not ready');
$db->fault=static function($sql) { return strpos($sql,'ALTER TABLE '.AwardsScoresContract::table('cards').' ADD CONSTRAINT')===0; };
ascRefuse(static function() use($db) { AwardsScoresSchema::ensure($db); }); $db->fault=null;
ascPrepare(); ascCheck($service->getCapabilities()['ready'],'Failed constraint DDL retries preserving data');
$db->Execute('ALTER TABLE '.AwardsScoresContract::table('outbox').' MODIFY COLUMN attempts BIGINT NOT NULL DEFAULT 0');
ascCheck($service->getCapabilities()['reason']==='upgrade_required','Unexpected column type refuses');
ascRefuse(static function() use($db) { AwardsScoresSchema::ensure($db); },'upgrade_required');
echo 'Stage 08 integrity: '.$GLOBALS['aej_checks']." checks passed.\n";
