<?php

use Illuminate\Support\Arr;
use Norea\Announce\Tests\TestCase;

uses(TestCase::class);

it('provides the same kebab-case keys and placeholders in all 23 locales', function () {
    $path = __DIR__.'/../../src/Resources/lang';
    $english = Arr::dot(require $path.'/en/app.php');
    $files = glob($path.'/*/app.php');
    expect($files)->toHaveCount(23);

    foreach ($files as $file) {
        $translations = Arr::dot(require $file);
        expect(array_keys($translations))->toBe(array_keys($english));

        foreach ($translations as $key => $value) {
            expect($key)->not->toContain('_');
            preg_match_all('/:[a-z]+/', $english[$key], $expected);
            preg_match_all('/:[a-z]+/', $value, $actual);
            expect($actual[0])->toBe($expected[0]);
        }
    }
});
