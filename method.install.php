<?php
if (!defined('CMS_VERSION')) { exit; }
$this->GetDependenciesGateway()->assertReady();
AwardsScoresSchema::ensure(cmsms()->GetDb());
$this->CreatePermission(AwardsScores::MANAGE_PERMISSION,AwardsScores::MANAGE_PERMISSION);
foreach (GroupOperations::get_instance()->LoadGroups() ?: [] as $group) {
    if ($group->name==='Admin') { $group->GrantPermission(AwardsScores::MANAGE_PERMISSION); break; }
}
$this->GetSettingsService()->initialize();
$this->GetTemplateService()->ensure();
$this->RegisterModulePlugin(true);
$this->RegisterProviders();
