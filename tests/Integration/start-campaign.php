<?php

use Illuminate\Validation\ValidationException;
use Norea\Announce\Services\CampaignService;

require __DIR__.'/bootstrap.php';

try {
    $campaign = app(CampaignService::class)->start([
        'product_id' => (int) ($argv[1] ?? 0),
        'subject' => 'Synthetic concurrent release',
        'body' => 'Test campaign for the local SMTP receiver.',
    ]);
    echo json_encode(['result' => 'created', 'campaign_id' => $campaign->id]).PHP_EOL;
} catch (ValidationException $exception) {
    echo json_encode(['result' => 'rejected', 'errors' => $exception->errors()]).PHP_EOL;
    exit(3);
}
