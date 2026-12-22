<?php

$bagisto = getenv('BAGISTO_ROOT');

if (! $bagisto || ! is_file($bagisto.'/vendor/autoload.php')) {
    throw new RuntimeException('Set BAGISTO_ROOT to an installed, seeded, disposable Bagisto 2.5.1 checkout.');
}

$loader = require $bagisto.'/vendor/autoload.php';
$loader->addPsr4('Norea\\Announce\\Tests\\', __DIR__);
if (! getenv('ANNOUNCE_HISTORICAL')) {
    $loader->addPsr4('Norea\\Announce\\', dirname(__DIR__).'/src');
}
putenv('APP_BASE_PATH='.$bagisto);

require __DIR__.'/Pest.php';
