<?php

// Classify actual JUnit assertion results, not just process exit codes.
declare(strict_types=1);

$xml = simplexml_load_file($argv[1] ?? '');
$version = $argv[2] ?? '';
if (! $xml) {
    fwrite(STDERR, "No test report\n");
    exit(1);
}
$classes = [];
$errors = [];
$detected = [];
foreach ($xml->xpath('//testcase') as $case) {
    $name = (string) $case['name'];
    $class = (string) $case['class'];
    $short = basename(str_replace('\\', '/', $class));
    $classes[$short] ??= ['pass' => 0, 'assertion_fail' => 0];
    $failure = $case->failure;
    if (isset($case->error) || isset($case->skipped)) {
        $errors[] = $short.': '.$name.' (error or skip)';

        continue;
    }
    if (count($failure)) {
        $message = (string) $failure;
        if (preg_match('/undefined method|Undefined constant|Class .*not found|ParseError|no tests executed|Connection refused|Base table or view not found/i', $message)) {
            $errors[] = $short.': '.$name.' (not behavioral evidence)';

            continue;
        }
        $classes[$short]['assertion_fail']++;
        $detected[] = $name.' '.(string) $failure;
        echo 'DETECTED ', $short, ': ', $name, ' / ', substr(preg_replace('/\s+/', ' ', (string) $failure), 0, 180), PHP_EOL;
    } else {
        $classes[$short]['pass']++;
    }
}
foreach ($classes as $class => $counts) {
    echo 'HISTORY ', $version, ' ', $class, ' ', json_encode($counts), PHP_EOL;
}
foreach ($errors as $error) {
    fwrite(STDERR, "INVALID HISTORY EVIDENCE: {$error}\n");
}
$expected = match ($version) {
    '1.1.0' => ['ProductInvariantTest', 'SubscriptionStateInvariantTest', 'CampaignBatchInvariantTest', 'HostAndDeliveryInvariantTest', 'CartTransitionInvariantTest', 'CatalogIntegrationInvariantTest', 'CampaignFaultInvariantTest'],
    '1.1.1' => ['HostAndDeliveryInvariantTest', 'CatalogIntegrationInvariantTest'],
    '1.1.2' => ['IntegrationContractTest'],
    default => [],
};
foreach ($expected as $class) {
    if (($classes[$class]['assertion_fail'] ?? 0) === 0) {
        $errors[] = 'Historical defect was not detected: '.$version.' '.$class;
        fwrite(STDERR, end($errors).PHP_EOL);
    }
}
$specific = match ($version) {
    '1.1.0' => [
        'Expected response status code [422] but received 200',
        'stale-cart revalidation entrypoint',
        'Accepted transport was not durably recorded',
        'Failed submission left an active campaign lock',
        'Subscribed product missing from merchant listing',
        'does not make the announcement menu active on an unrelated route',
        'unsubscribe-request',
        'partitions every eligible recipient exactly once',
        'Listing query cost scales with catalog cardinality',
        'Listing returned an unbounded collection',
        'Rendering a card queried announcement state across catalog products',
    ],
    '1.1.1' => [
        'does not globally substitute native Cart or Menu implementations',
        'serializes every bounded card status request as a JSON list',
        'enforces every declared merchant field type and bound',
    ],
    '1.1.2' => ['requires native menu entries for navigable ACL permissions'],
    default => [],
};
foreach ($specific as $contract) {
    if (! array_filter($detected, fn ($failure) => str_contains($failure, $contract))) {
        $errors[] = 'Missing historical counterexample '.$version.': '.$contract;
        fwrite(STDERR, end($errors).PHP_EOL);
    }
}
exit($errors || ! $classes ? 1 : 0);
