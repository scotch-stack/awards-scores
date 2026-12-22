<?php
require __DIR__.'/support/stage09.php';

function as10Approve(int $entry): void
{
    global $entriesModule,$module;
    as09Manager();
    $gateway = new class($module) {
        private $events;
        public function __construct($events) { $this->events = $events; }
        public function getEntryReadyRecipe($event,$category) {
            $recipe = $this->events->GetJudgingService()->getCategoryRecipe($event,$category);
            return ['event'=>$recipe['event'],'category'=>$recipe['category']+['snapshot_price'=>'0.00']];
        }
    };
    $contacts = new class { public function recordEntryActivity($data) {} };
    $service = new AwardsEntriesLifecycleService($entriesModule,$entriesModule->GetEntryAuthorizationService(),$gateway,$contacts,
        null,null,null,null,null,null,null,null,$entriesModule->GetTransactionCoordinator());
    $service->approve(AwardsEntriesActor::centralAdmin(7),$entry);
}

if (getenv('AS10_RACE_CARD')) {
    $row = $judges->GetRepository()->find((int)getenv('AS10_RACE_JUDGE'));
    $store->users[(int)$row['mams_user_id']] = ['email'=>$row['canonical_email'],'groups'=>[$store->groups['awardsJudges']],'eligible'=>true];
    as09Login(['mams_user_id'=>(int)$row['mams_user_id']]);
    $scoring = $scores->GetScoringService();
    $card = $scoring->getOwnCard((int)getenv('AS10_RACE_CARD'));
    echo "ready\n";
    flush();
    fgets(STDIN);
    try {
        if (getenv('AS10_RACE_APPROVE')) {
            as10Approve((int)getenv('AS10_RACE_APPROVE'));
        } else {
            $patch = ['marks'=>[['entry_id'=>(int)getenv('AS10_RACE_ENTRY'),'content_revision'=>1,
                'question_reference_id'=>(int)getenv('AS10_RACE_REF'),'mark'=>(int)getenv('AS10_RACE_VALUE')]]];
            $scoring->savePatch($card['card_id'],$patch,$card['edit_version'],$card['generation']);
        }
        echo "saved\n";
    } catch (Throwable $e) {
        $reason = method_exists($e,'getReasonCode') ? $e->getReasonCode() : get_class($e);
        $details = [];
        for ($cause=$e;$cause;$cause=$cause->getPrevious()) { $details[] = get_class($cause).' ('.$cause->getCode().'): '.$cause->getMessage(); }
        echo $reason."\n".implode("\n",$details)."\n";
    }
    exit;
}

$judge = as09NewJudge('Score race');
foreach ([false,true] as $includeApproval) {
    as09Manager();
    $event = ascEvent();
    $ref = $module->GetJudgingService()->getCategoryRecipe($event,4)['questions'][0]['reference_id'];
    $entry = as09Entry($event);
    $new = as09Entry($event,'In review');
    $assignment = $scores->GetInvitationService()->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16)));
    as09Login($judge);
    $card = $scores->GetInvitationService()->acceptInvitation($assignment['assignment_id'],bin2hex(random_bytes(16)))['card_id'];
    $workers = [];
    try {
        for ($i=0;$i<2;++$i) {
            $env = getenv();
            $env['AEJ_WORKER_PREFIX'] = cms_db_prefix();
            $env['ASC_FIXTURE_ASSETS'] = $assets;
            $env['AS10_RACE_CARD'] = (string)$card;
            $env['AS10_RACE_JUDGE'] = (string)$judge['judge_id'];
            $env['AS10_RACE_ENTRY'] = (string)$entry;
            $env['AS10_RACE_REF'] = (string)$ref;
            $env['AS10_RACE_VALUE'] = (string)$i;
            if ($includeApproval && $i===1) { $env['AS10_RACE_APPROVE'] = (string)$new; }
            $process = proc_open([PHP_BINARY,__FILE__],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env,['bypass_shell'=>true]);
            if (!is_resource($process)) { throw new RuntimeException('Cannot start a Scores race worker'); }
            $workers[] = [$process,$pipes];
        }
        foreach ($workers as [$process,$pipes]) { ascCheck(trim((string)fgets($pipes[1]))==='ready','Worker read opening version'); }
        foreach ($workers as [$process,$pipes]) { fwrite($pipes[0],"go\n"); }
        $results = [];
        $diagnostics = [];
        foreach ($workers as [$process,$pipes]) {
            $results[] = trim((string)fgets($pipes[1]));
            $diagnostics[] = trim(stream_get_contents($pipes[1]));
            ascCheck(stream_get_contents($pipes[2])==='','Race worker has no transport errors');
        }
        $view = $scores->GetScoringService()->getOwnCard($card);
        if ($includeApproval) {
            if (in_array($results[1],['stale_version','provider_unavailable'],true) && str_contains($diagnostics[1],'(1020)')) {
                ascCheck($results[0]==='saved' && ($view['marks'][$entry][$ref] ?? null)===0 && !isset($view['entries'][$new]) &&
                    $view['generation']===1,'MariaDB snapshot conflict rolls approval back without changing the saved mark or roster');
                as10Approve($new);
                as09Login($judge);
                $view = $scores->GetScoringService()->getOwnCard($card);
            } else {
                ascCheck($results[1]==='saved','Approval either commits or reports the known native snapshot conflict. '.json_encode([$results,$diagnostics]));
            }
            ascCheck(isset($view['entries'][$new]) && !isset($view['marks'][$new]) && $view['generation']===2
                && ($results[0]==='saved' ? ($view['marks'][$entry][$ref] ?? null)===0 : $results[0]==='stale_version' && !isset($view['marks'][$entry])),
                'Approval serializes with score save and leaves the new Entry unscored. '.json_encode([$results,$diagnostics,$view['entries'],$view['marks']]));
        } else {
            $winner = array_search('saved',$results,true);
            ascCheck($winner!==false && $results[1-$winner]==='stale_version' && ($view['marks'][$entry][$ref] ?? null)===$winner,
                'Two simultaneous patches cannot overwrite the winning version');
        }
    } finally {
        foreach ($workers as [$process,$pipes]) {
            if (proc_get_status($process)['running']) { proc_terminate($process); }
            foreach ($pipes as $pipe) { fclose($pipe); }
            proc_close($process);
        }
    }
}
echo 'Stage 10 actual-driver score races: '.$GLOBALS['aej_checks']." checks passed.\n";
