<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Norea\Announce\Services\ComingSoon;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Models\ProductAttributeValue;
use Webkul\Product\Tests\Concerns\ProductTestBench;

require __DIR__.'/../Integration/bootstrap.php';

if (config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== 'release-db'
    || config('database.connections.mysql.database') !== 'announce_release') {
    throw new RuntimeException('Run this verifier only in the isolated release-test container.');
}

$check = static function (bool $ok, string $failure): void {
    if (! $ok) {
        throw new RuntimeException($failure);
    }
};
$tables = ['announce_subscribers', 'announce_campaigns', 'announce_deliveries'];
$attribute = fn () => app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
$snapshot = static fn () => [
    DB::table('products')->orderBy('id')->get()->toJson(),
    DB::table('product_attribute_values')->whereIn(
        'attribute_id',
        DB::table('attributes')->where('code', 'status')->select('id')
    )->orderBy('id')->get()->toJson(),
];

switch ($argv[1] ?? '') {
    case 'installed':
        foreach ($tables as $table) {
            $check(Schema::hasTable($table), "Installation missed {$table}.");
        }
        $installed = $attribute();
        $check($installed && $installed->is_user_defined && (string) $installed->default_value === '0', 'Coming Soon is not installed with default off.');
        $check(Schema::hasColumns('announce_subscribers', ['confirmed_at', 'notified_at']), 'Subscription schema is incomplete.');
        $check(Route::has('shop.announce.notify') && Route::has('admin.marketing.announcements.index'), 'Composer discovery did not register the extension routes.');
        $check(! is_dir(resource_path('views/vendor/shop')), 'Extension wrote a shop override into the host.');
        echo "PASS: clean package discovery, schema, attributes, and no copied host views.\n";

        break;

    case 'uninstall':
        $fixtures = new class
        {
            use ProductTestBench;
        };
        $product = $fixtures->createSimpleProduct();
        $installed = $attribute();
        ProductAttributeValue::create([
            'product_id' => $product->id, 'attribute_id' => $installed->id,
            'boolean_value' => true, 'unique_id' => $product->id.'|'.$installed->id,
        ]);
        $check(app(ComingSoon::class)->enabled($product->id), 'Unable to create Coming Soon fixture for uninstall.');

        $before = $snapshot();
        $path = realpath(__DIR__.'/../../src/Database/Migrations');
        $count = count(glob($path.'/*.php'));
        $result = Artisan::call('migrate:rollback', [
            '--step' => $count, '--path' => [$path], '--realpath' => true, '--force' => true,
        ]);
        echo Artisan::output();
        $check($result === 0, 'Package migration rollback failed.');
        foreach ($tables as $table) {
            $check(! Schema::hasTable($table), "Package table {$table} survived rollback.");
        }
        $check($attribute()?->id === $installed->id && app(ComingSoon::class)->enabled($product->id), 'Conservative uninstall lost Coming Soon data.');
        app(AttributeRepository::class)->delete($installed->id);

        $check($attribute() === null && ! ProductAttributeValue::where('attribute_id', $installed->id)->exists(), 'Explicit removal did not clear the attribute and its values.');
        $check($snapshot() === $before, 'Uninstall changed products or their statuses.');
        echo "PASS: package tables rolled back; optional attribute removal preserved products and statuses.\n";

        break;

    case 'removed':
        foreach ($tables as $table) {
            $check(! Schema::hasTable($table), "Package table {$table} returned after Composer removal.");
        }
        $check(! class_exists(ComingSoon::class) && ! Route::has('shop.announce.notify'), 'Extension classes or routes survived Composer removal.');
        $check(Schema::hasTable('products') && Route::has('shop.product_or_category.index'), 'Core Bagisto did not bootstrap after removal.');
        echo "PASS: Bagisto bootstraps cleanly after Composer removal.\n";

        break;

    case 'active-preflight':
        $campaign = DB::table('announce_campaigns')->where('subject', 'Legacy')->value('id');
        $check($campaign !== null, 'Missing legacy campaign fixture.');
        $check(! Schema::hasColumn('announce_campaigns', 'active_product_id'), 'Expected a legacy schema before upgrade.');
        DB::table('announce_campaigns')->where('id', $campaign)->update(['status' => 'queued']);

        try {
            $migration = require __DIR__.'/../../src/Database/Migrations/2026_12_17_000005_secure_announcements.php';
            $rejected = false;

            try {
                $migration->up();
            } catch (RuntimeException $exception) {
                $rejected = str_contains($exception->getMessage(), 'resolve unfinished campaigns');
            }

            $check($rejected && ! Schema::hasColumn('announce_campaigns', 'active_product_id')
                && ! Schema::hasColumn('announce_subscribers', 'confirmed_at')
                && DB::table('announce_campaigns')->where('id', $campaign)->value('status') === 'queued', 'Active campaign did not block the migration without changing legacy data.');
        } finally {
            DB::table('announce_campaigns')->where('id', $campaign)->update(['status' => 'done']);
        }

        echo "PASS: active legacy campaign blocks migration before schema or campaign changes.\n";

        break;

    default:
        throw new RuntimeException('Choose installed, uninstall, removed or active-preflight.');
}
