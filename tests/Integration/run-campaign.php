<?php

use Norea\Announce\Services\CampaignService;

require __DIR__.'/bootstrap.php';

$locale = app()->getLocale();
app(CampaignService::class)->run((int) ($argv[1] ?? 0));

if ($locale !== app()->getLocale()) {
    throw new RuntimeException('Worker locale was not restored.');
}

echo 'PASS: campaign execution completed and locale restored.'.PHP_EOL;
