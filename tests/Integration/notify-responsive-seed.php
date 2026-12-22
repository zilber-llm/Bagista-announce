<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Tests\Concerns\ProductTestBench;

$root = getenv('BAGISTO_ROOT') ?: '/app';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e): never {
    fwrite(STDERR, $e::class.': '.$e->getMessage().PHP_EOL);
    exit(1);
});

if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== (getenv('NOTIFY_PROOF_DB') ?: 'announce112_notify') || ! preg_match('/\Aannounce[_0-9]/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Run synthetic fixture only in layout proof.');
}
$locale = app()->getLocale();
$suffix = getenv('ANNOUNCE_FIXTURE_SUFFIX') ?: 'v112';
if (! preg_match('/^[a-z0-9-]+$/D', $suffix)) {
    throw new RuntimeException('Invalid fixture suffix');
}
$fixtures = new class
{
    use ProductTestBench;
};

$future = $fixtures->createSimpleProduct([
    'name' => ['locale' => $locale, 'text_value' => 'Book announced for responsive review'],
    'url_key' => ['locale' => $locale, 'text_value' => 'announced-layout-review-'.$suffix],
    'short_description' => ['locale' => $locale, 'text_value' => '<p>Illustrated sample title with accessible preorder information in the details column.</p>'],
]);
$ordinary = $fixtures->createSimpleProduct([
    'name' => ['locale' => $locale, 'text_value' => 'Regular item for responsive comparison'],
    'url_key' => ['locale' => $locale, 'text_value' => 'regular-layout-review-'.$suffix],
]);
$attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
$future->attribute_values()->create(['attribute_id' => $attribute->id, 'boolean_value' => true, 'unique_id' => $future->id.'|'.$attribute->id]);

foreach ([$future, $ordinary] as $product) {
    $canvas = imagecreatetruecolor(700, 700);
    $paper = imagecolorallocate($canvas, 228, 231, 234);
    $ink = imagecolorallocate($canvas, 55, 66, 94);
    imagefill($canvas, 0, 0, $paper);
    imagefilledrectangle($canvas, 120, 80, 580, 620, $ink);
    ob_start();
    imagepng($canvas);
    $bytes = ob_get_clean();
    $path = "products/{$product->id}/responsive-fixture.png";
    Storage::disk('public')->put($path, $bytes);
    DB::table('product_images')->insert(['product_id' => $product->id, 'type' => 'images', 'path' => $path, 'position' => 1]);
}
echo json_encode(['future' => $future->url_key, 'ordinary' => $ordinary->url_key], JSON_THROW_ON_ERROR), PHP_EOL;
