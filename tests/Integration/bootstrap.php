<?php

use Illuminate\Contracts\Console\Kernel;

$root = getenv('BAGISTO_ROOT');

if (! $root || ! is_file($root.'/vendor/autoload.php')) {
    throw new RuntimeException('BAGISTO_ROOT must point to a disposable Bagisto 2.5.1 installation.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$fail = static function (Throwable $exception): never {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
};

try {
    $app->make(Kernel::class)->bootstrap();
} catch (Throwable $exception) {
    $fail($exception);
}

// Laravel renders console exceptions but may otherwise let a standalone PHP script exit 0.
set_exception_handler($fail);

if (! app()->environment('testing') || ! str_starts_with(config('database.connections.mysql.database'), 'announce_')) {
    throw new RuntimeException('Only APP_ENV=testing and an announce_* test database are permitted.');
}
