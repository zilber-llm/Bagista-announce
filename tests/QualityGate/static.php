<?php

declare(strict_types=1);

// Package-wide inventory. Accumulate failures so one missing locale cannot hide another.
$root = getenv('QUALITY_PACKAGE_ROOT') ?: dirname(__DIR__, 2);
$errors = [];
$fail = static function (string $why) use (&$errors): void {
    $errors[] = $why;
};
$flatten = static function (array $map, string $prefix = '') use (&$flatten): array {
    $out = [];
    foreach ($map as $key => $value) {
        $path = $prefix.$key;
        if (is_array($value)) {
            $out += $flatten($value, $path.'.');
        } else {
            $out[$path] = $value;
        }
    }

    return $out;
};
$localeRoot = $root.'/src/Resources/lang';
$locales = glob($localeRoot.'/*', GLOB_ONLYDIR);
if (count($locales) !== 23) {
    $fail('Expected coverage of all 23 supported Bagisto locales, received '.count($locales));
}
$host = getenv('BAGISTO_ROOT');
if ($host && is_dir($host.'/packages/Webkul/Shop/src/Resources/lang')) {
    $hostLocales = array_map('basename', glob($host.'/packages/Webkul/Shop/src/Resources/lang/*', GLOB_ONLYDIR));
    $actualLocales = array_map('basename', $locales);
    sort($hostLocales);
    sort($actualLocales);
    if ($hostLocales !== $actualLocales) {
        $fail('Locale inventory differs from the supported host: '.json_encode(array_values(array_diff($hostLocales, $actualLocales))));
    }
}
$inventory = [];
foreach ($locales as $locale) {
    foreach (glob($locale.'/*.php') as $file) {
        $inventory[basename($file)] = true;
    }
}
foreach (array_keys($inventory) as $file) {
    $reference = $localeRoot.'/en/'.$file;
    if (! is_file($reference)) {
        $fail('Missing canonical English translation: '.$file);

        continue;
    }
    $expected = $flatten(require $reference);
    foreach ($locales as $locale) {
        $path = $locale.'/'.$file;
        if (! is_file($path)) {
            $fail(basename($locale).'/'.$file.' missing ('.count($expected).' keys)');

            continue;
        }
        $actual = $flatten(require $path);
        foreach (array_diff_key($expected, $actual) as $key => $_) {
            $fail(basename($locale).'/'.$file.': missing '.$key);
        }
        foreach (array_diff_key($actual, $expected) as $key => $_) {
            $fail(basename($locale).'/'.$file.': unexpected '.$key);
        }
        foreach (array_intersect_key($actual, $expected) as $key => $value) {
            if (! is_string($value) || trim($value) === '' || ! preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)*$/D', $key)) {
                $fail(basename($locale).'/'.$file.': invalid key/value '.$key);

                continue;
            }
            preg_match_all('/:[a-zA-Z][a-zA-Z0-9_-]*/', (string) $expected[$key], $a);
            preg_match_all('/:[a-zA-Z][a-zA-Z0-9_-]*/', $value, $b);
            sort($a[0]);
            sort($b[0]);
            if ($a[0] !== $b[0]) {
                $fail(basename($locale).'/'.$file.': placeholder mismatch '.$key);
            }
            // Common legitimate short identical labels (e.g. Email) are not assumed mistranslated.
            if (basename($locale) !== 'en' && $value === $expected[$key] && str_word_count($value) >= 4) {
                $fail(basename($locale).'/'.$file.': untranslated sentence '.$key);
            }
        }
    }
}
// Also detect a key referenced by the package but absent even from the canonical locale.
$canonical = [];
foreach (glob($localeRoot.'/en/*.php') as $file) {
    foreach ($flatten(require $file) as $key => $_) {
        $canonical[basename($file, '.php').'.'.$key] = true;
    }
}
$seenKeys = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src')) as $file) {
    if (! $file->isFile() || ! in_array($file->getExtension(), ['php', 'js', 'vue'], true) || str_contains($file->getPathname(), '/Resources/lang/')) {
        continue;
    }
    preg_match_all('/[\x27\x22]announce::([a-z0-9-]+(?:\.[a-z0-9-]+)+)[\x27\x22]/', file_get_contents($file->getPathname()), $matches);
    foreach ($matches[1] as $key) {
        // announce:: is also the Blade namespace; only known translation namespaces apply.
        $namespace = explode('.', $key)[0].'.php';
        if (isset($inventory[$namespace])) {
            $seenKeys[$key] = $file->getFilename();
        }
    }
}
foreach (array_diff_key($seenKeys, $canonical) as $key => $file) {
    $fail('Missing canonical translation '.$key.' referenced by '.$file);
}
// A reviewed independent status glossary catches semantic regressions in translated state labels.
$glossary = require __DIR__.'/status-glossary.php';
foreach ($glossary as $locale => $terms) {
    if (! is_file($localeRoot.'/'.$locale.'/app.php')) {
        $fail('Status glossary locale missing: '.$locale);

        continue;
    }
    $actual = $flatten(require $localeRoot.'/'.$locale.'/app.php');
    foreach ($terms as $key => $expected) {
        if (($actual[$key] ?? null) !== $expected) {
            $fail('Status glossary mismatch: '.$locale.' '.$key);
        }
    }
}
$routes = glob($root.'/src/Routes/*.php');
foreach ($routes as $file) {
    preg_match_all('/->name\([\x27\x22]([^\x27\x22]+)[\x27\x22]\)/', file_get_contents($file), $matches);
    foreach ($matches[1] as $route) {
        if (! preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)*\.?$/D', $route)) {
            $fail(basename($file).': non-standard symbolic route name '.$route);
        }
    }
}
// Discover every extension model and ensure it has the Bagisto/Concord structure.
$modulePath = $root.'/src/Providers/ModuleServiceProvider.php';
$module = is_file($modulePath) ? file_get_contents($modulePath) : '';
if ($module === '') {
    $fail('Missing native Concord module provider');
}
foreach (glob($root.'/src/Models/*.php') as $file) {
    $name = basename($file, '.php');
    if (str_ends_with($name, 'Proxy')) {
        continue;
    }
    foreach (['Contracts/'.$name.'.php', 'Models/'.$name.'Proxy.php', 'Repositories/'.$name.'Repository.php'] as $required) {
        if (! is_file($root.'/src/'.$required)) {
            $fail('Model '.$name.' missing '.$required);
        }
    }
    $source = file_get_contents($file);
    if (! str_contains($source, '$fillable') || str_contains($source, '$guarded') || ! str_contains($module, $name.'::class')) {
        $fail('Model '.$name.' must declare fillable fields and be registered with Concord');
    }
}
foreach (['Http/Controllers', 'Jobs', 'Services', 'DataGrids', 'Resources/views'] as $directory) {
    if (! is_dir($root.'/src/'.$directory)) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src/'.$directory)) as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $source = file_get_contents($file->getPathname());
        if (preg_match('/\bDB\s*::|->\s*getModel\s*\(\s*\)\s*->\s*newQuery\s*\(/', $source)) {
            $fail('Data access outside repository: '.$file->getFilename());
        }
    }
}
$composer = json_decode(file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
if (isset($composer['extra']['branch-alias'])) {
    $fail('Stale branch-alias in distribution metadata');
}
if (isset($composer['require']['bagisto/bagisto'])) {
    $fail('Bagisto is the Composer root; a direct root requirement breaks archive installation');
}
$manifestPath = $root.'/src/Resources/manifest.php';
$manifest = is_file($manifestPath) ? require $manifestPath : [];
$version = $manifest['version'] ?? '';
if ($version === '') {
    $fail('Missing release manifest version');
}
$readme = file_get_contents($root.'/README.md');
if (! preg_match('/This README covers \*\*'.preg_quote($version, '/').'\*\*/', $readme)) {
    $fail('README current version must match manifest '.$version);
}
if (! is_file($root.'/docs/releases/'.$version.'.md')) {
    $fail('Missing current release notes '.$version);
}
// Menu entries are a native configuration contract, not simply arbitrary links in HTML.
$aclFile = $root.'/src/Config/acl.php';
$acl = is_file($aclFile) ? require $aclFile : [];
if (! $acl) {
    $fail('Missing native ACL configuration');
}
$menuPath = $root.'/src/Config/admin-menu.php';
$menu = is_file($menuPath) ? require $menuPath : [];
$menuKeys = array_column($menu, 'key');
foreach ($acl as $permission) {
    $key = $permission['key'];
    // Top-level navigable permission groups have an index route; action-only ACL permissions need no menu.
    if (array_filter((array) $permission['route'], static fn ($r) => str_ends_with($r, '.index')) && ! in_array($key, $menuKeys, true)) {
        $fail('Native menu missing for navigable permission '.$key);
    }
}
foreach ($errors as $error) {
    fwrite(STDERR, 'FAIL: '.$error.PHP_EOL);
}
echo 'Static contracts: '.count($locales).' locales, '.count($inventory).' namespaces, '.count($routes).' route files, '.count($errors).' failures'.PHP_EOL;
exit($errors ? 1 : 0);
