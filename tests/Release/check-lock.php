<?php

$before = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$after = json_decode(file_get_contents($argv[2]), true, flags: JSON_THROW_ON_ERROR);

foreach (['packages', 'packages-dev'] as $group) {
    $hostPackages = array_values(array_filter($after[$group], fn ($package) => $package['name'] !== 'norea/bagisto-announce'));

    if ($hostPackages !== $before[$group]) {
        throw new RuntimeException("The extension changed the Bagisto lock entries in {$group}.");
    }
}

echo "PASS: Bagisto runtime and development lock entries are unchanged.\n";
