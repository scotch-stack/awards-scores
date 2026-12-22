<?php
if (!defined('CMS_VERSION')) { exit; }
if (!isset($params['request']) || !$params['request'] instanceof AwardsEntriesJudgingParticipantProviderRequest) { return; }
$params['request']->provide($this->GetJudgingParticipantProvider());
