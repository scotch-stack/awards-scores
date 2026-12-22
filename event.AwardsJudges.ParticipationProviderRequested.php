<?php
if (!defined('CMS_VERSION')) { exit; }
if (!isset($params['request']) || !$params['request'] instanceof AwardsJudgesParticipationProviderRequest) { return; }
$params['request']->provide($this->GetParticipationProvider());
