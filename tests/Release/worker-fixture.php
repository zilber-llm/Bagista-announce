<?php

use Illuminate\Support\Facades\DB;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Models\Campaign;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\CampaignService;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Models\ProductAttributeValue;
use Webkul\Product\Tests\Concerns\ProductTestBench;

require __DIR__.'/../Integration/bootstrap.php';

if (config('database.connections.mysql.host') !== 'release-db'
    || config('database.connections.mysql.database') !== 'announce_release') {
    throw new RuntimeException('Run this verifier only in the isolated release-test container.');
}

$check = static function (bool $ok, string $failure): void {
    if (! $ok) {
        throw new RuntimeException($failure);
    }
};
$phase = $argv[1] ?? '';
$statePath = '/work/smtp-fixture.json';

if ($phase === 'queue') {
    $check(config('queue.default') === 'database', 'SMTP test requires the database queue.');
    $before = DB::table('jobs')->max('id') ?? 0;
    $fixtures = new class
    {
        use ProductTestBench;
    };
    $product = $fixtures->createSimpleProduct();
    $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
    ProductAttributeValue::create([
        'product_id' => $product->id, 'attribute_id' => $attribute->id,
        'boolean_value' => true, 'unique_id' => $product->id.'|'.$attribute->id,
    ]);
    $subscriber = Subscriber::create([
        'product_id' => $product->id, 'email' => 'smtp-worker@example.test', 'locale' => 'en', 'confirmed_at' => now(),
    ]);
    $campaign = app(CampaignService::class)->start([
        'product_id' => $product->id, 'subject' => 'Release worker fixture', 'body' => 'Synthetic local test',
    ]);
    $created = DB::table('jobs')->where('id', '>', $before)->get();
    $jobs = $created->filter(fn ($row) => json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR)['displayName'] === SendAnnouncementCampaign::class);
    $check($jobs->count() === 1, 'Expected exactly one campaign job; captured '.$created->count().' jobs, including '.$jobs->count().' campaigns.');
    // Keep host catalog-indexing jobs out of this SMTP-only worker.
    DB::table('jobs')->where('id', $jobs->sole()->id)->update(['queue' => 'announce-mail']);
    file_put_contents($statePath, json_encode(['subscriber' => $subscriber->id, 'campaign' => $campaign->id], JSON_THROW_ON_ERROR));

    return;
}

$ids = json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
$subscriber = Subscriber::findOrFail($ids['subscriber']);
$campaign = Campaign::findOrFail($ids['campaign']);
$delivery = Delivery::where('campaign_id', $campaign->id)->sole();

if ($phase === 'failure') {
    $check($subscriber->notified_at === null && $campaign->sent_count === 0 && $delivery->status === 'pending', 'SMTP failure incorrectly marked a recipient as sent.');
    $job = DB::table('jobs')->where('queue', 'announce-mail')->sole();
    $check((int) $job->attempts === 1 && (int) $job->available_at > time(), 'Worker did not schedule a delayed retry.');
    DB::table('jobs')->where('id', $job->id)->update(['available_at' => time() - 1]);
    echo "PASS: real worker delayed retry after SMTP refusal; no false Sent.\n";

    return;
}

$check(in_array($phase, ['success', 'duplicate'], true), 'Unknown worker test phase.');
$check($subscriber->notified_at !== null && $campaign->sent_count === 1
    && $campaign->status === 'done' && $delivery->status === 'sent', 'SMTP retry did not mark and finalize the delivery.');
$check(DB::table('jobs')->where('queue', 'announce-mail')->count() === 0 && DB::table('failed_jobs')->count() === 0, 'Campaign worker did not drain normally.');
$check(is_file('/work/smtp-received') && file('/work/smtp-received') === ["accepted\n"], 'SMTP receiver did not accept exactly one message.');

if ($phase === 'success') {
    SendAnnouncementCampaign::dispatch($campaign->id)->onQueue('announce-mail');
} else {
    echo "PASS: real SMTP retry delivered exactly once, including a duplicate job.\n";
}
