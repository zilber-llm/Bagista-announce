<?php

it('matches package manifest to the changelog release version', function () {
    $root = dirname(__DIR__, 2);
    $manifest = require $root.'/src/Resources/manifest.php';
    $changelog = file_get_contents($root.'/CHANGELOG.md');

    expect(preg_match('/^## (\d+\.\d+\.\d+)$/m', $changelog, $version))->toBe(1)
        ->and($manifest['version'])->toBe($version[1]);
});

it('uses the correct Hindi copy for a pending delivery', function () {
    $translations = require dirname(__DIR__, 2).'/src/Resources/lang/hi_IN/app.php';

    expect(data_get($translations, 'admin.status.queued'))->toBe('लंबित');
});

it('keeps low-level model query construction out of controllers, services and data grids', function () {
    $root = dirname(__DIR__, 2).'/src';

    foreach (['Http/Controllers', 'Services', 'DataGrids'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory));

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $source = file_get_contents($file->getPathname());
                $usesRawModelQuery = preg_match('/->\s*getModel\s*\(\s*\)\s*->\s*newQuery\s*\(/', $source);

                expect($usesRawModelQuery)->toBe(0, $file->getFilename().' must call a repository method.');
            }
        }
    }
});

it('declares a clean distribution without a source branch alias', function () {
    $root = dirname(__DIR__, 2);
    $manifest = json_decode(file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $attributes = file_get_contents($root.'/.gitattributes');

    expect($manifest['extra'])->not->toHaveKey('branch-alias')
        ->and($attributes)->toContain('/.github export-ignore', '/tests export-ignore', '/docs/review-evidence export-ignore');
});
