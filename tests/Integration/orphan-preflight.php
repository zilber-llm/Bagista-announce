<?php

require __DIR__.'/bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (DB::table('announce_campaigns')->whereNotNull('active_product_id')->exists()) {
    throw new RuntimeException('Drain test campaigns before this destructive schema test.');
}

if (Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$id = DB::table('announce_subscribers')->insertGetId([
    'product_id' => 2147483647, 'email' => 'orphan@example.test', 'created_at' => now(), 'updated_at' => now(),
]);

try {
    $migration = require __DIR__.'/../../src/Database/Migrations/2026_12_17_000005_secure_announcements.php';
    $rejected = false;

    try {
        $migration->up();
    } catch (RuntimeException $exception) {
        $rejected = str_contains($exception->getMessage(), 'orphan rows');
    }

    if (! $rejected || Schema::hasColumn('announce_subscribers', 'confirmed_at') || ! DB::table('announce_subscribers')->where('id', $id)->exists()) {
        throw new RuntimeException('Orphan preflight did not preserve data and prevent schema changes.');
    }

    echo 'PASS: orphan row blocked migration before schema changes; row was preserved.'.PHP_EOL;
} finally {
    DB::table('announce_subscribers')->where('id', $id)->delete();
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
}
