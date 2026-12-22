<?php
if (!defined('CMS_VERSION')) { exit; }
// Durable exclusion survives implicit DDL commits. A failed partial teardown
// stays unavailable for diagnosis; installation must never clear that state.
$this->GetTransactionCoordinator()->prepareUninstall();
foreach ([['AwardsEntries','JudgingAccessProviderRequested'],['AwardsEntries','JudgingParticipantProviderRequested'],['AwardsJudges','ParticipationProviderRequested']] as [$owner,$event]) {
    $this->RemoveEventHandler($owner,$event);
}
$this->GetTemplateService()->remove();
// Break owned FK cycles explicitly, without disabling connection-wide FK checks.
foreach (AwardsScoresSchema::definitions() as $suffix=>$definition) {
    $table=AwardsScoresContract::table($suffix);
    $rows=AwardsScoresContract::rows(cmsms()->GetDb(),"SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_TYPE='FOREIGN KEY'",[$table]);
    foreach ($rows as $row) {
        if (!preg_match('/^asc_[a-f0-9]{24}$/D',$row['CONSTRAINT_NAME'])) { throw new AwardsScoresJudgingStorageException(); }
        AwardsScoresContract::execute(cmsms()->GetDb(),'ALTER TABLE '.$table.' DROP FOREIGN KEY `'.$row['CONSTRAINT_NAME'].'`');
    }
}
foreach (array_reverse(array_keys(AwardsScoresSchema::definitions())) as $suffix) {
    AwardsScoresContract::execute(cmsms()->GetDb(),'DROP TABLE '.AwardsScoresContract::table($suffix));
}
$this->RemovePreference();
$this->RemovePermission(AwardsScores::MANAGE_PERMISSION);
// No assets/uploads, scheduler jobs or dependency identities are owned here.
