<?php

use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Norea\Announce\Models\Campaign;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Providers\AnnounceServiceProvider;
use Norea\Announce\Services\ComingSoon;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Tests\Concerns\ProductTestBench;

[$executable, $mode, $file] = $argv;
$root = getenv('BAGISTO_ROOT');
require $root.'/vendor/autoload.php';

if ($mode === 'baseline') {
    $old = getenv('ANNOUNCE_V111');
    if (! is_file($old.'/src/Providers/AnnounceServiceProvider.php')) {
        throw new RuntimeException('An exact published v1.1.1 checkout is required.');
    }
    $loader = new ClassLoader;
    $loader->addPsr4('Norea\\Announce\\', $old.'/src');
    $loader->register(true);
}
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
});

if (! app()->environment('testing') || ! str_starts_with(DB::connection()->getDatabaseName(), 'announce_')) {
    throw new RuntimeException('Only a disposable announce_* database may be used.');
}

$provider = (new ReflectionClass(AnnounceServiceProvider::class))->getFileName();
if ($mode === 'baseline' && ! str_starts_with($provider, realpath($old).'/')) {
    throw new RuntimeException('Baseline did not load v1.1.1.');
}
if ($mode !== 'baseline' && str_contains($provider, 'extension-v111')) {
    throw new RuntimeException('Candidate still loads v1.1.1.');
}

if ($mode === 'baseline') {
    $fixture = new class
    {
        use ProductTestBench;
    };
    $product = $fixture->createSimpleProduct();
    $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
    $product->attribute_values()->create([
        'attribute_id' => $attribute->id, 'boolean_value' => true, 'unique_id' => $product->id.'|'.$attribute->id,
    ]);
    $subscriber = Subscriber::create([
        'product_id' => $product->id, 'email' => 'upgrade-v111@example.test',
        'name' => 'Preserved synthetic reader', 'locale' => 'en',
        'confirmed_at' => '2026-01-01 10:00:00', 'notified_at' => '2026-01-02 12:00:00',
    ]);
    $campaign = Campaign::create([
        'product_id' => $product->id, 'subject' => 'v1.1.1 synthetic', 'body' => 'Keep original message',
        'status' => 'done', 'total_recipients' => 1, 'sent_count' => 1,
    ]);
    $delivery = Delivery::create([
        'campaign_id' => $campaign->id, 'subscriber_id' => $subscriber->id, 'status' => 'sent',
        'sent_at' => '2026-01-02 12:00:00',
    ]);
    $before = ['subscriber' => $subscriber->fresh()->toArray(), 'campaign' => $campaign->fresh()->toArray(), 'delivery' => $delivery->fresh()->toArray()];
    file_put_contents($file, json_encode($before, JSON_THROW_ON_ERROR));
    echo "Created Coming Soon flag, subscribed buyer, campaign and sent delivery on exact v1.1.1.\n";
} else {
    $before = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $after = [
        'subscriber' => Subscriber::findOrFail($before['subscriber']['id'])->toArray(),
        'campaign' => Campaign::findOrFail($before['campaign']['id'])->toArray(),
        'delivery' => Delivery::findOrFail($before['delivery']['id'])->toArray(),
    ];
    if ($after !== $before || ! app(ComingSoon::class)->enabled((int) $before['subscriber']['product_id'])) {
        throw new RuntimeException('The upgrade changed historical data or the Coming Soon flag.');
    }
    echo "Preserved the flag, subscriber, campaign and sent delivery from v1.1.1.\n";
}
