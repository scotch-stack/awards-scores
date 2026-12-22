<?php
if (!defined('CMS_VERSION')) { exit; }
if (!isset($params['request']) || !$params['request'] instanceof AwardsEntriesJudgingAccessProviderRequest) { return; }
$params['request']->provide($this->GetJudgingAccessProvider());
