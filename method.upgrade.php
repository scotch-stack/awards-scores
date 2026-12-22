<?php
if (!defined('CMS_VERSION')) { exit; }
// Initial foundation retry/populated preservation, not an invented legacy migration.
$this->GetDependenciesGateway()->assertReady();
AwardsScoresSchema::ensure(cmsms()->GetDb());
$this->CreatePermission(AwardsScores::MANAGE_PERMISSION,AwardsScores::MANAGE_PERMISSION);
$this->GetSettingsService()->initialize();
$this->GetTemplateService()->ensure();
$this->GetTemplateService()->upgradeSharedPresentation();
$this->RegisterModulePlugin(true);
$this->RegisterProviders();
