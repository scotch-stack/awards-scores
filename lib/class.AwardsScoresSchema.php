<?php
/** Owned DDL only; ordinary capabilities never initialise or repair storage. */
final class AwardsScoresSchema
{
    public const VERSION = 1;
    public static function definitions(): array {
        $id='INT NOT NULL'; $counter='BIGINT NOT NULL DEFAULT 1'; $time='DATETIME NOT NULL';
        $anchor=['event_id'=>$id,'category_id'=>$id,'region_id'=>$id];
        $session=['session_id'=>$id]+$anchor;
        $card=['card_id'=>$id,'entry_id'=>$id];
        return [
            'maintenance'=>['columns'=>['control_id'=>$id,'state'=>"VARCHAR(16) NOT NULL DEFAULT 'active'",'schema_version'=>'INT NOT NULL DEFAULT 1'],
                'keys'=>['PRIMARY KEY(control_id)'],'checks'=>["control_id=1","state IN ('active','removing')",'schema_version=1']],
            'categories'=>['columns'=>['session_id'=>'INT NOT NULL AUTO_INCREMENT']+$anchor+['binding_key'=>'CHAR(32) NOT NULL',
                'state'=>"VARCHAR(16) NOT NULL DEFAULT 'open'",'generation'=>$counter,'ever_confirmed'=>'TINYINT NOT NULL DEFAULT 0',
                'closure_kind'=>'VARCHAR(16) NULL','closure_actor_type'=>'VARCHAR(32) NULL','closure_actor_id'=>'INT NULL',
                'closed_at'=>'DATETIME NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(session_id)','UNIQUE KEY category(event_id,category_id)','UNIQUE KEY binding(binding_key)',
                    'UNIQUE KEY session_anchor(session_id,event_id,category_id,region_id)'],
                'checks'=>["state IN ('open','closed')",'generation>0','ever_confirmed IN (0,1)',
                    "(state='open' AND closure_kind IS NULL AND closure_actor_type IS NULL AND closure_actor_id IS NULL AND closed_at IS NULL) OR (state='closed' AND closure_kind IS NOT NULL AND closure_kind IN ('normal','reduced') AND closure_actor_type IS NOT NULL AND closure_actor_id IS NOT NULL AND closure_actor_id>0 AND closed_at IS NOT NULL AND ever_confirmed=1)"]],
            'assignments'=>['columns'=>['assignment_id'=>'INT NOT NULL AUTO_INCREMENT','session_id'=>$id,'judge_id'=>$id,
                'state'=>"VARCHAR(16) NOT NULL DEFAULT 'pending'",'active_slot'=>'TINYINT NULL DEFAULT 1','slot_id'=>'INT NULL',
                'created_at'=>$time,'accepted_at'=>'DATETIME NULL','ended_at'=>'DATETIME NULL'],
                'keys'=>['PRIMARY KEY(assignment_id)','UNIQUE KEY active_judge(session_id,judge_id,active_slot)',
                    'UNIQUE KEY assignment_anchor(assignment_id,session_id,judge_id)','UNIQUE KEY assignment_session(assignment_id,session_id)',
                    'KEY judge(judge_id,session_id)'],
                'foreign'=>[['session_id','categories','session_id'],['slot_id,session_id','replacement_slots','slot_id,session_id']],
                'checks'=>['judge_id>0',"state IN ('pending','accepted','declined','withdrawn','conflicted','replaced')",
                    "(state IN ('pending','accepted') AND active_slot IS NOT NULL AND active_slot=1) OR (state IN ('declined','withdrawn','conflicted','replaced') AND active_slot IS NULL)"]],
            'replacement_slots'=>['columns'=>['slot_id'=>'INT NOT NULL AUTO_INCREMENT','session_id'=>$id,'outgoing_assignment_id'=>$id,
                'incoming_assignment_id'=>'INT NULL','state'=>"VARCHAR(16) NOT NULL DEFAULT 'pending'",'reason'=>'VARCHAR(2000) NOT NULL',
                'actor_type'=>'VARCHAR(32) NOT NULL','actor_id'=>$id,'created_at'=>$time,'resolved_at'=>'DATETIME NULL'],
                'keys'=>['PRIMARY KEY(slot_id)','UNIQUE KEY outgoing(outgoing_assignment_id)','UNIQUE KEY slot_session(slot_id,session_id)'],
                'foreign'=>[['session_id','categories','session_id'],['outgoing_assignment_id,session_id','assignments','assignment_id,session_id'],
                    ['incoming_assignment_id,session_id','assignments','assignment_id,session_id']],
                'checks'=>["state IN ('pending','resolved','excluded')"]],
            'cards'=>['columns'=>['card_id'=>'INT NOT NULL AUTO_INCREMENT','assignment_id'=>$id,'session_id'=>$id,'judge_id'=>$id,
                'state'=>"VARCHAR(16) NOT NULL DEFAULT 'draft'",'edit_version'=>$counter,'generation'=>$counter,'created_at'=>$time,
                'submitted_at'=>'DATETIME NULL','review_actor_type'=>'VARCHAR(32) NULL','review_actor_id'=>'INT NULL',
                'reviewed_at'=>'DATETIME NULL','return_reason'=>'VARCHAR(2000) NULL'],
                'keys'=>['PRIMARY KEY(card_id)','UNIQUE KEY assignment(assignment_id)','UNIQUE KEY category_judge(session_id,judge_id)',
                    'UNIQUE KEY card_anchor(card_id,session_id,judge_id)','UNIQUE KEY card_session(card_id,session_id)'],
                'foreign'=>[['assignment_id,session_id,judge_id','assignments','assignment_id,session_id,judge_id']],
                'checks'=>["state IN ('draft','submitted','confirmed')",'edit_version>0','generation>0']],
            'marks'=>['columns'=>$card+$session+['question_reference_id'=>$id,'question_scope'=>'VARCHAR(8) NOT NULL',
                'question_category_id'=>$id,'question_id'=>$id,'content_revision'=>$counter,'mark'=>'BIGINT NOT NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(card_id,entry_id,question_reference_id)','KEY entry(entry_id,card_id)'],
                'foreign'=>[['card_id,session_id','cards','card_id,session_id'],['session_id,event_id,category_id,region_id','categories','session_id,event_id,category_id,region_id']],
                'checks'=>['entry_id>0','question_reference_id>0','question_id>0','content_revision>0','mark>=0',
                    "(question_scope='core' AND question_category_id=0) OR (question_scope='category' AND question_category_id=category_id)"]],
            'wow'=>['columns'=>['card_id'=>$id,'session_id'=>$id,'entry_id'=>$id,'content_revision'=>$counter,'points'=>'INT NOT NULL'],
                'keys'=>['PRIMARY KEY(card_id)','KEY entry(entry_id,card_id)'],
                'foreign'=>[['card_id,session_id','cards','card_id,session_id']],
                'checks'=>['entry_id>0','content_revision>0','points BETWEEN 1 AND 10']],
            'feedback'=>['columns'=>$card+['session_id'=>$id,'current_text'=>'MEDIUMTEXT NOT NULL','moderation_state'=>"VARCHAR(16) NOT NULL DEFAULT 'pending'",
                'moderation_actor_type'=>'VARCHAR(32) NULL','moderation_actor_id'=>'INT NULL','moderated_at'=>'DATETIME NULL','modified_at'=>$time],
                'keys'=>['PRIMARY KEY(card_id,entry_id)'],'foreign'=>[['card_id,session_id','cards','card_id,session_id']],
                'checks'=>['entry_id>0',"moderation_state IN ('pending','approved','edited')"]],
            'participants'=>['columns'=>['session_id'=>$id,'entry_id'=>$id,'content_revision'=>$counter,'created_at'=>$time],
                'keys'=>['PRIMARY KEY(session_id,entry_id)'],'foreign'=>[['session_id','categories','session_id']],
                'checks'=>['entry_id>0','content_revision>0']],
            'included_panel'=>['columns'=>['session_id'=>$id,'card_id'=>$id,'judge_id'=>$id,'created_at'=>$time],
                'keys'=>['PRIMARY KEY(session_id,card_id)','UNIQUE KEY panel_judge(session_id,judge_id)'],
                'foreign'=>[['card_id,session_id,judge_id','cards','card_id,session_id,judge_id']]],
            'results'=>['columns'=>['session_id'=>$id,'entry_id'=>$id,'criteria_total'=>'BIGINT NOT NULL','wow_total'=>'BIGINT NOT NULL',
                'total'=>'BIGINT NOT NULL','score_rank'=>$id,'created_at'=>$time],
                'keys'=>['PRIMARY KEY(session_id,entry_id)'],'foreign'=>[['session_id,entry_id','participants','session_id,entry_id']],
                'checks'=>['criteria_total>=0','wow_total>=0','total>=0','score_rank>0','total-wow_total=criteria_total']],
            'tie_decisions'=>['columns'=>['decision_id'=>'INT NOT NULL AUTO_INCREMENT','session_id'=>$id,'operation_id'=>'CHAR(32) NOT NULL',
                'head_judge_id'=>$id,'reason'=>'VARCHAR(2000) NOT NULL','result_identity'=>'CHAR(64) NOT NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(decision_id)','UNIQUE KEY operation(operation_id)','UNIQUE KEY decision_session(decision_id,session_id)'],
                'foreign'=>[['session_id','categories','session_id']],'checks'=>['head_judge_id>0']],
            'placements'=>['columns'=>['session_id'=>$id,'entry_id'=>$id,'place'=>$id,'decision_id'=>'INT NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(session_id,entry_id)','UNIQUE KEY place(session_id,place)'],
                'foreign'=>[['session_id,entry_id','results','session_id,entry_id'],['decision_id,session_id','tie_decisions','decision_id,session_id']],
                'checks'=>['place BETWEEN 1 AND 3']],
            'discard_challenges'=>['columns'=>['token_hash'=>'CHAR(64) NOT NULL','operation_id'=>'CHAR(32) NOT NULL','session_id'=>$id,
                'actor_type'=>'VARCHAR(32) NOT NULL','actor_id'=>$id,'patch_digest'=>'CHAR(64) NOT NULL','generation'=>$counter,
                'card_versions'=>'TEXT NOT NULL','discard_set'=>'TEXT NOT NULL','expires_at'=>$time,'consumed_at'=>'DATETIME NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(token_hash)','KEY operation(operation_id)'],'foreign'=>[['session_id','categories','session_id']],
                'checks'=>['generation>0']],
            'operations'=>['columns'=>['operation_id'=>'CHAR(32) NOT NULL','session_id'=>$id,'actor_type'=>'VARCHAR(32) NOT NULL',
                'actor_id'=>$id,'operation_kind'=>'VARCHAR(64) NOT NULL','request_digest'=>'CHAR(64) NOT NULL',
                'result_identity'=>'CHAR(64) NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(operation_id)'],'foreign'=>[['session_id','categories','session_id']]],
            'audit'=>['columns'=>['audit_id'=>'INT NOT NULL AUTO_INCREMENT','operation_id'=>'CHAR(32) NOT NULL','session_id'=>$id,
                'assignment_id'=>'INT NULL','judge_id'=>'INT NULL','actor_type'=>'VARCHAR(32) NOT NULL','actor_id'=>$id,
                'operation_kind'=>'VARCHAR(64) NOT NULL','from_state'=>'VARCHAR(32) NULL','to_state'=>'VARCHAR(32) NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(audit_id)','KEY session(session_id,audit_id)'],'foreign'=>[['operation_id','operations','operation_id'],
                    ['session_id','categories','session_id']]],
            'outbox'=>['columns'=>['message_id'=>'INT NOT NULL AUTO_INCREMENT','operation_key'=>'CHAR(64) NOT NULL','session_id'=>$id,
                'judge_id'=>'INT NULL','message_kind'=>'VARCHAR(64) NOT NULL','milestone'=>'VARCHAR(8) NULL','deadline_revision'=>'BIGINT NULL',
                'state'=>"VARCHAR(16) NOT NULL DEFAULT 'pending'",'attempts'=>'INT NOT NULL DEFAULT 0','next_attempt_at'=>'DATETIME NULL','created_at'=>$time],
                'keys'=>['PRIMARY KEY(message_id)','UNIQUE KEY operation(operation_key)','KEY delivery(state,next_attempt_at)'],
                'foreign'=>[['session_id','categories','session_id']],
                'checks'=>["state IN ('pending','sending','sent','retry','attention','suppressed')",'attempts>=0',
                    "milestone IS NULL OR milestone IN ('7d','48h','24h','overdue')",'deadline_revision IS NULL OR deadline_revision>0']],
        ];
    }
    private static function constraint(string $table,string $kind,int $index): string { return 'asc_'.substr(hash('sha256',$table.$kind.$index),0,24); }
    private static function columns($db,string $table): array {
        return AwardsScoresContract::rows($db,'SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_MAXIMUM_LENGTH,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$table]);
    }
    private static function foreign($db,string $table): array {
        return AwardsScoresContract::rows($db,'SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.TABLE_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION',[$table]);
    }
    private static function checks($db,string $table): array {
        return AwardsScoresContract::rows($db,"SELECT c.CONSTRAINT_NAME,c.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS c JOIN information_schema.TABLE_CONSTRAINTS t ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK'",[$table]);
    }
    public static function ensure($db): void {
        self::assertRuntime($db);
        // DDL must not silently commit a caller's work. This preflight itself
        // changes no data and refuses an already active transaction.
        AwardsScoresContract::execute($db,'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $control= self::columns($db,AwardsScoresContract::table('maintenance'));
        if ($control) {
            $rows=AwardsScoresContract::rows($db,'SELECT state FROM '.AwardsScoresContract::table('maintenance').' WHERE control_id=1');
            if ($rows && $rows[0]['state']!=='active') { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
        }
        foreach (self::definitions() as $suffix=>$definition) {
            $table=AwardsScoresContract::table($suffix);
            $found=AwardsScoresContract::rows($db,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
            if (!$found) {
                $parts=[]; foreach ($definition['columns'] as $column=>$ddl) { $parts[]=$column.' '.$ddl; }
                AwardsScoresContract::execute($db,'CREATE TABLE '.$table.' ('.implode(',',array_merge($parts,$definition['keys'])).') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
            }
        }
        // All tables precede FKs, including the nullable assignment/slot cycle.
        foreach (self::definitions() as $suffix=>$definition) {
            $table=AwardsScoresContract::table($suffix); $existing=array_column(self::foreign($db,$table),'CONSTRAINT_NAME');
            foreach ($definition['foreign'] ?? [] as $i=>$fk) {
                $name=self::constraint($table,'fk',$i);
                if (!in_array($name,$existing,true)) { AwardsScoresContract::execute($db,'ALTER TABLE '.$table.' ADD CONSTRAINT `'.$name.'` FOREIGN KEY ('.$fk[0].') REFERENCES '.AwardsScoresContract::table($fk[1]).' ('.$fk[2].') ON DELETE RESTRICT ON UPDATE RESTRICT'); }
            }
            $existing=array_column(self::checks($db,$table),'CONSTRAINT_NAME');
            foreach ($definition['checks'] ?? [] as $i=>$check) {
                $name=self::constraint($table,'ck',$i);
                if (!in_array($name,$existing,true)) { AwardsScoresContract::execute($db,'ALTER TABLE '.$table.' ADD CONSTRAINT `'.$name.'` CHECK ('.$check.')'); }
            }
        }
        self::assertStorage($db,false);
        AwardsScoresContract::execute($db,'INSERT IGNORE INTO '.AwardsScoresContract::table('maintenance')." (control_id,state,schema_version) VALUES (1,'active',1)");
        self::assertStorage($db);
    }
    private static function normalizeDefault($value) {
        if ($value===null || $value==='NULL') { return null; }
        return is_string($value) && strlen($value)>=2 && $value[0]==="'" && substr($value,-1)==="'" ? substr($value,1,-1) : (string)$value;
    }
    /** Canonical expression tree: drivers add/remove redundant parentheses.
     * Preserve precedence and literal case; never compare by stripping brackets.
     * Only the small, explicit CHECK grammar used above is admitted.
     */
    private static function normalizeCheck(string $clause): string {
        $clause=preg_replace("/_utf8mb4(?=')/i",'',$clause);
        preg_match_all("/`[^`]+`|'[^']*'|[a-z_][a-z0-9_]*|[0-9]+|>=|<=|<>|!=|[()=><,+-]/i",$clause,$matches);
        $tokens=$matches[0];
        if (preg_replace('/\s+/','',implode('',$tokens))!==preg_replace('/\s+/','',$clause)) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
        $tokens=array_map(static function($token) { return $token[0]==="'" ? $token : strtolower(trim($token,'`')); },$tokens);
        $index=0; $parse=null;
        $parse=static function(int $minimum=0) use(&$parse,&$tokens,&$index) {
            $token=$tokens[$index++] ?? null;
            if ($token==='(') {
                $left=$parse(); if (($tokens[$index++] ?? null)!==')') { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            } elseif ($token!==null && preg_match("/^(?:[a-z_][a-z0-9_]*|[0-9]+|'[^']*')$/D",$token)) { $left=$token; }
            else { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            $priority=['or'=>1,'and'=>2,'='=>3,'>'=>3,'<'=>3,'>='=>3,'<='=>3,'<>' =>3,'!='=>3,'is'=>3,'in'=>3,'between'=>3,'-'=>4,'+'=>4];
            while (isset($tokens[$index],$priority[$tokens[$index]]) && $priority[$tokens[$index]]>=$minimum) {
                $op=$tokens[$index++]; $level=$priority[$op];
                if ($op==='in') {
                    if (($tokens[$index++] ?? null)!=='(') { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
                    $list=[]; do { $list[]=$parse(4); $separator=$tokens[$index++] ?? null; } while ($separator===',');
                    if ($separator!==')') { throw new AwardsScoresJudgingStorageException('upgrade_required'); } $left=[$op,$left,$list];
                } elseif ($op==='between') {
                    $low=$parse(4); if (($tokens[$index++] ?? null)!=='and') { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
                    $left=[$op,$left,$low,$parse(4)];
                } else {
                    if ($op==='is' && ($tokens[$index] ?? null)==='not') { $op='is not'; ++$index; }
                    $left=[$op,$left,$parse($level+1)];
                }
            }
            return $left;
        };
        $tree=$parse();
        if ($index!==count($tokens)) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
        return json_encode($tree,JSON_THROW_ON_ERROR);
    }
    public static function assertStorage($db,bool $control=true): void {
        foreach (self::definitions() as $suffix=>$definition) {
            $table=AwardsScoresContract::table($suffix);
            $meta=AwardsScoresContract::rows($db,'SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
            if (count($meta)!==1 || strtolower($meta[0]['ENGINE'])!=='innodb' || $meta[0]['TABLE_COLLATION']!=='utf8mb4_bin') { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            $columns=self::columns($db,$table);
            if (array_column($columns,'COLUMN_NAME')!==array_keys($definition['columns'])) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            foreach ($columns as $column) {
                $ddl=$definition['columns'][$column['COLUMN_NAME']]; preg_match('/^([A-Z]+)(?:\((\d+)\))?/',$ddl,$type);
                preg_match("/ DEFAULT ('[^']*'|[0-9]+)/",$ddl,$default);
                if ($column['DATA_TYPE']!==strtolower($type[1]) || $column['IS_NULLABLE']!==(strpos($ddl,'NOT NULL')!==false?'NO':'YES') ||
                    self::normalizeDefault($column['COLUMN_DEFAULT'])!==(isset($default[1])?self::normalizeDefault($default[1]):null) ||
                    strpos($column['COLUMN_TYPE'],'unsigned')!==false || $column['EXTRA']!==(strpos($ddl,'AUTO_INCREMENT')!==false?'auto_increment':'') ||
                    (isset($type[2]) && (int)$column['CHARACTER_MAXIMUM_LENGTH']!==(int)$type[2]) ||
                    ($column['COLLATION_NAME']!==null && $column['COLLATION_NAME']!=='utf8mb4_bin')) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            }
            $rows=AwardsScoresContract::rows($db,'SELECT INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$table]); $indexes=[];
            foreach ($rows as $row) {
                $indexes[$row['INDEX_NAME']]['columns'][]=$row['COLUMN_NAME']; $indexes[$row['INDEX_NAME']]['unique']=(string)$row['NON_UNIQUE']==='0';
                if ($row['SUB_PART']!==null) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            }
            foreach ($definition['keys'] as $key) {
                preg_match('/^(PRIMARY KEY|UNIQUE KEY|KEY)(?: ([a-z_]+))?\(([^)]+)\)$/',$key,$match); $found=false;
                foreach ($indexes as $name=>$index) { if ($index['columns']===explode(',',$match[3]) && ($match[1]==='KEY'||$index['unique']) && ($match[1]!=='PRIMARY KEY'||$name==='PRIMARY')) { $found=true; } }
                if (!$found) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            }
            $actual=[];
            foreach (self::foreign($db,$table) as $row) { $actual[$row['CONSTRAINT_NAME']][]=$row['COLUMN_NAME'].'|'.$row['REFERENCED_TABLE_NAME'].'|'.$row['REFERENCED_COLUMN_NAME'].'|'.$row['DELETE_RULE'].'|'.$row['UPDATE_RULE']; }
            $expected=[];
            foreach ($definition['foreign'] ?? [] as $i=>$fk) {
                foreach (explode(',',$fk[0]) as $j=>$column) { $expected[self::constraint($table,'fk',$i)][]=$column.'|'.AwardsScoresContract::table($fk[1]).'|'.explode(',',$fk[2])[$j].'|RESTRICT|RESTRICT'; }
            }
            ksort($actual); ksort($expected);
            if ($actual!==$expected) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
            $actual=[]; foreach (self::checks($db,$table) as $row) { $actual[$row['CONSTRAINT_NAME']]=self::normalizeCheck($row['CHECK_CLAUSE']); }
            $expected=[]; foreach ($definition['checks'] ?? [] as $i=>$check) { $expected[self::constraint($table,'ck',$i)]=self::normalizeCheck($check); }
            ksort($actual); ksort($expected);
            if ($actual!==$expected) { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
        }
        if ($control) {
            $rows=AwardsScoresContract::rows($db,'SELECT control_id,state,schema_version FROM '.AwardsScoresContract::table('maintenance'));
            if (count($rows)!==1 || (string)$rows[0]['control_id']!=='1' || $rows[0]['state']!=='active' || (string)$rows[0]['schema_version']!=='1') { throw new AwardsScoresJudgingStorageException('upgrade_required'); }
        }
    }
    public static function assertRuntime($db): void {
        if (PHP_INT_SIZE!==8 || !($db instanceof \CMSMS\Database\mysqli\Connection)) { throw new AwardsScoresJudgingDependencyException('unsupported_runtime'); }
        $rows=AwardsScoresContract::rows($db,'SELECT VERSION() AS version'); $value=$rows[0]['version'] ?? '';
        if (!is_string($value) || !preg_match('/^(\d+\.\d+\.\d+)/',$value,$match)) { throw new AwardsScoresJudgingDependencyException('unsupported_runtime'); }
        $maria=stripos($value,'MariaDB')!==false; $version=$match[1];
        if ($maria ? (version_compare($version,'10.6.0','<') || version_compare($version,'11.9.0','>=')) :
            (version_compare($version,'8.0.16','<') || version_compare($version,'8.5.0','>='))) { throw new AwardsScoresJudgingDependencyException('unsupported_runtime'); }
        if ($maria) {
            $checks=AwardsScoresContract::rows($db,'SELECT @@session.check_constraint_checks AS enabled');
            if ((string)($checks[0]['enabled'] ?? '')!=='1') { throw new AwardsScoresJudgingDependencyException('unsupported_runtime'); }
        } else {
            $disabled=AwardsScoresContract::rows($db,"SELECT TABLE_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,?)=? AND CONSTRAINT_TYPE='CHECK' AND ENFORCED<>'YES'",[strlen(cms_db_prefix().'module_awardsscores_'),cms_db_prefix().'module_awardsscores_']);
            if ($disabled) { throw new AwardsScoresJudgingDependencyException('unsupported_runtime'); }
        }
    }
    /** No populated/reference-bearing install has an automatic erasure policy. */
    public static function assertEmpty($db): void {
        foreach (array_keys(self::definitions()) as $suffix) {
            if ($suffix!=='maintenance' && AwardsScoresContract::rows($db,'SELECT 1 FROM '.AwardsScoresContract::table($suffix).' LIMIT 1')) { throw new AwardsScoresJudgingConcurrencyException('participants_locked'); }
        }
    }
}
