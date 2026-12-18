<?php

use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Console\Kernel;
use Norea\Announce\Models\Campaign;
use Norea\Announce\Models\Subscriber;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Models\ProductAttributeValue;
use Webkul\Product\Tests\Concerns\ProductTestBench;

$root = getenv('BAGISTO_ROOT');
$legacy = getenv('ANNOUNCE_V100');
$snapshot = $argv[1] ?? null;

if (! $root || ! $legacy || ! $snapshot || ! is_file($legacy.'/src/Providers/AnnounceServiceProvider.php')) {
    throw new RuntimeException('Set BAGISTO_ROOT, ANNOUNCE_V100 and a snapshot output path. Use a seeded, disposable host.');
}

require $root.'/vendor/autoload.php';
$loader = new ClassLoader;
$loader->addPsr4('Norea\\Announce\\', $legacy.'/src');
$loader->register(true);
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$fail = static function (Throwable $exception): never {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
};

try {
    $kernel->bootstrap();
} catch (Throwable $exception) {
    $fail($exception);
}

// Laravel renders console exceptions but may otherwise let a standalone PHP script exit 0.
set_exception_handler($fail);

if (! app()->environment('testing') || ! str_starts_with(config('database.connections.mysql.database'), 'announce_')) {
    throw new RuntimeException('Only a testing announce_* database may be used.');
}

if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException($kernel->output());
}

echo $kernel->output();
$demo = new class
{
    use ProductTestBench;
};
$product = $demo->createSimpleProduct();
$attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
ProductAttributeValue::create([
    'product_id' => $product->id, 'attribute_id' => $attribute->id, 'boolean_value' => true,
    'unique_id' => $product->id.'|'.$attribute->id,
]);
$subscriber = Subscriber::create([
    'product_id' => $product->id, 'email' => 'legacy@example.test', 'name' => 'Preserve legacy name',
    'locale' => 'en', 'notified_at' => '2026-01-01 12:00:00',
]);
Campaign::create([
    'product_id' => $product->id, 'subject' => 'Legacy', 'body' => 'Synthetic legacy campaign', 'status' => 'done',
]);
file_put_contents($snapshot, json_encode([
    'product_id' => $product->id, 'attribute_id' => $attribute->id, 'subscriber_id' => $subscriber->id,
    'subscriber' => $subscriber->toArray(),
    'value' => ProductAttributeValue::where('attribute_id', $attribute->id)->orderBy('id')->get()->toArray(),
], JSON_PRETTY_PRINT));
echo 'PASS: v1.0.0 fixture created.'.PHP_EOL;
