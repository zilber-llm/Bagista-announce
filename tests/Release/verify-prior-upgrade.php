<?php

use Illuminate\Support\Facades\DB;
use Norea\Announce\Models\Campaign;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\ComingSoon;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Models\ProductAttributeValue;
use Webkul\Product\Tests\Concerns\ProductTestBench;

require __DIR__.'/../Integration/bootstrap.php';

if (config('database.connections.mysql.host') !== 'release-db'
    || config('database.connections.mysql.database') !== 'announce_release') {
    throw new RuntimeException('Run this verifier only in the isolated release-test container.');
}

$version = $argv[2] ?? '1.1.0';
if (! preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
    throw new RuntimeException('Expected a stable version.');
}
$path = '/work/upgrade-fixture-'.$version.'.json';

$snapshot = static fn (array $ids): array => [
    'product' => (int) $ids['product'],
    'flag' => app(ComingSoon::class)->enabled((int) $ids['product']),
    'subscriber' => (array) DB::table('announce_subscribers')->find($ids['subscriber']),
    'campaign' => (array) DB::table('announce_campaigns')->find($ids['campaign']),
    'delivery' => (array) DB::table('announce_deliveries')->find($ids['delivery']),
    'settings' => DB::table('core_config')->whereIn('id', $ids['settings'] ?? [])->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
];

if (($argv[1] ?? '') === 'seed') {
    $fixtures = new class
    {
        use ProductTestBench;
    };

    $product = $fixtures->createSimpleProduct();
    $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
    ProductAttributeValue::create([
        'product_id' => $product->id, 'attribute_id' => $attribute->id, 'boolean_value' => true,
        'unique_id' => $product->id.'|'.$attribute->id,
    ]);
    $subscriber = Subscriber::create([
        'product_id' => $product->id, 'email' => 'upgrade-'.$version.'@example.test', 'locale' => 'en',
        'confirmed_at' => '2026-01-01 11:00:00', 'notified_at' => '2026-01-01 12:00:00',
    ]);
    $campaign = Campaign::create([
        'product_id' => $product->id, 'subject' => 'Synthetic '.$version.' upgrade',
        'body' => 'Previously sent', 'status' => 'done', 'sent_count' => 1,
    ]);
    $delivery = Delivery::create([
        'campaign_id' => $campaign->id, 'subscriber_id' => $subscriber->id, 'status' => 'sent',
        'sent_at' => '2026-01-01 12:00:00',
    ]);
    $settings = [];
    foreach (config('core') as $group) {
        if (! str_starts_with((string) ($group['name'] ?? ''), 'announce::')) {
            continue;
        }
        foreach ($group['fields'] ?? [] as $field) {
            $code = $group['key'].'.'.$field['name'];
            $value = match ($field['type']) {
                'boolean' => '1',
                'text', 'textarea' => 'Previous version '.$version,
                default => throw new RuntimeException('Declare an upgrade fixture for '.$code),
            };
            $scope = ['code' => $code, 'channel_code' => ! empty($field['channel_based']) ? core()->getCurrentChannelCode() : null, 'locale_code' => ! empty($field['locale_based']) ? app()->getLocale() : null];
            DB::table('core_config')->updateOrInsert($scope, ['value' => $value, 'updated_at' => now()]);
            $settings[] = DB::table('core_config')->where($scope)->value('id');
        }
    }
    $ids = [
        'product' => $product->id, 'subscriber' => $subscriber->id,
        'campaign' => $campaign->id, 'delivery' => $delivery->id, 'settings' => $settings,
    ];
    $data = $snapshot($ids);

    if (! $data['flag'] || ! $data['subscriber'] || ! $data['campaign'] || ! $data['delivery']) {
        throw new RuntimeException('Prior fixture was not fully seeded.');
    }

    file_put_contents($path, json_encode(['ids' => $ids, 'data' => $data], JSON_THROW_ON_ERROR));
    echo "PASS: v{$version} fixture created with an accepted delivery.\n";

    return;
}

if (($argv[1] ?? '') !== 'check') {
    throw new RuntimeException('Choose seed or check for the v1.1.0 upgrade verifier.');
}

$fixture = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$current = $snapshot($fixture['ids']);

foreach (['subscriber', 'campaign', 'delivery'] as $record) {
    // Additional candidate columns are allowed; all columns from v1.1.0 must be preserved.
    $current[$record] = array_intersect_key($current[$record], $fixture['data'][$record]);
}

foreach ($current['settings'] as $index => $setting) {
    if (isset($fixture['data']['settings'][$index])) {
        $current['settings'][$index] = array_intersect_key($setting, $fixture['data']['settings'][$index]);
    }
}

if ($current !== $fixture['data']) {
    throw new RuntimeException('Upgrade changed an existing Coming Soon flag, subscriber, campaign or accepted delivery.');
}

echo "PASS: upgrade from v{$version} preserved the flag, subscription, campaign and accepted delivery.\n";
