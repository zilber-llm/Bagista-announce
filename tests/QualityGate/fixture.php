<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Webkul\User\Models\Role;

$root = getenv('BAGISTO_ROOT') ?: '/app';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e): never {
    fwrite(STDERR, $e::class.': '.$e->getMessage().PHP_EOL);
    exit(1);
});
if (! app()->environment('testing') || ! preg_match('/^announce[_0-9]/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Use only a disposable announce_* database in testing mode.');
}
if (($argv[1] ?? '') === 'acl') {
    $permissions = [];
    foreach (config('acl') as $entry) {
        if (! str_starts_with((string) ($entry['name'] ?? ''), 'announce::')) {
            continue;
        }
        foreach ((array) $entry['route'] as $name) {
            if (str_ends_with($name, '.index')) {
                $permissions[] = ['key' => $entry['key'], 'label' => trans($entry['name']), 'url' => route($name, [], false)];
            }
        }
    }
    if (! $permissions) {
        throw new RuntimeException('No navigable permissions discovered');
    }
    echo json_encode($permissions, JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}
if (($argv[1] ?? '') === 'role-user') {
    $name = $argv[2] ?? '';
    $key = $argv[3] ?? '';
    if (! preg_match('/^quality-gate-[0-9]+$/D', $name)) {
        throw new RuntimeException('Synthetic roles only');
    }
    $role = Role::where('name', $name)->sole();
    $actual = $role->permissions;
    $parents = explode('.', $key);
    $expected = ['dashboard'];
    for ($i = 1; $i <= count($parents); $i++) {
        $expected[] = implode('.', array_slice($parents, 0, $i));
    }
    sort($expected);
    sort($actual);
    if ($expected !== $actual) {
        throw new RuntimeException('Role tree did not persist exact child and ancestors: '.json_encode($actual));
    }
    $email = $name.'@example.test';
    DB::table('admins')->insert(['name' => $name, 'email' => $email, 'password' => bcrypt('quality-test-only-123'), 'role_id' => $role->id, 'status' => true, 'created_at' => now(), 'updated_at' => now()]);
    echo json_encode(['email' => $email], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}
if (($argv[1] ?? '') === 'layout') {
    $copy = $argv[2] ?? throw new RuntimeException('Layout copy required');
    $channel = core()->getCurrentChannelCode();
    $locale = core()->getDefaultLocaleCodeFromDefaultChannel();
    foreach (['button' => $copy, 'enabled' => '1', 'consent_required' => '1'] as $field => $value) {
        DB::table('core_config')->updateOrInsert([
            'code' => 'general.announce.settings.'.$field,
            'channel_code' => $channel,
            'locale_code' => $field === 'button' ? $locale : null,
        ], ['value' => $value, 'updated_at' => now()]);
    }
    Artisan::call('responsecache:clear');
    echo 'LAYOUT_READY', PHP_EOL;
    exit(0);
}
$metadata = [];
foreach (config('core') as $group) {
    if (! str_contains((string) ($group['name'] ?? ''), 'announce::') || empty($group['fields'])) {
        continue;
    }
    $segments = explode('.', $group['key']);
    $url = route('admin.configuration.index', array_slice($segments, 0, 2), false);
    $fields = [];
    foreach ($group['fields'] as $field) {
        $code = $group['key'].'.'.$field['name'];
        $fields[] = [
            'code' => $code,
            'name' => '',
            'type' => $field['type'],
            'rules' => $field['validation'] ?? '',
        ];
        $parts = explode('.', $code);
        $fields[count($fields) - 1]['name'] = array_shift($parts).implode('', array_map(static fn ($p) => '['.$p.']', $parts));
    }
    $metadata[] = ['url' => $url, 'fields' => $fields];
}
if (! $metadata) {
    throw new RuntimeException('No merchant configuration discovered.');
}
echo json_encode($metadata, JSON_THROW_ON_ERROR), PHP_EOL;
