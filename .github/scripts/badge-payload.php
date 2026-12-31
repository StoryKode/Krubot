<?php
declare(strict_types=1);

/**
 * badge-payload.php — emits a Gist PATCH payload for a JUnit XML.
 *
 * Usage:   php badge-payload.php <junit.xml>
 * Env:     BADGE_VARIANT (optional) — e.g. "85" → files tests-85.json, etc.
 * Output:  JSON to stdout (ready for `curl -X PATCH -d @-`)
 * Exit:    0 = ok, 1 = error (message on stderr)
*/

$junitFile = $argv[1] ?? null;
if (!$junitFile || !is_file($junitFile)) {
    fwrite(STDERR, "JUnit file not found: " . ($junitFile ?? '(none)') . PHP_EOL);
    exit(1);
}

$x = @simplexml_load_file($junitFile);
if ($x === false) {
    fwrite(STDERR, "Invalid JUnit XML: $junitFile" . PHP_EOL);
    exit(1);
}

// ── Variant support: "85" → "-85" suffix on filenames
$variant = getenv('BADGE_VARIANT') ?: '';
$variant = preg_replace('/[^a-zA-Z0-9_-]/', '', $variant);
$suffix  = $variant !== '' ? '-' . $variant : '';

// ── Parse aggregate counts — handles both <testsuites> and <testsuite> roots
$tests = $assertions = $failures = $errors = $skipped = 0;
$rootName = $x->getName();

if ($rootName === 'testsuites') {
    $ts = $x->testsuite[0] ?? null;
    if ($ts !== null) {
        $tests      = (int)($ts['tests']      ?? 0);
        $assertions = (int)($ts['assertions'] ?? 0);
        $failures   = (int)($ts['failures']   ?? 0);
        $errors     = (int)($ts['errors']     ?? 0);
        $skipped    = (int)($ts['skipped']    ?? 0);
    }
} elseif ($rootName === 'testsuite') {
    $tests      = (int)($x['tests']      ?? 0);
    $assertions = (int)($x['assertions'] ?? 0);
    $failures   = (int)($x['failures']   ?? 0);
    $errors     = (int)($x['errors']     ?? 0);
    $skipped    = (int)($x['skipped']    ?? 0);
}

// ── Fallback: count testcase nodes directly
if ($tests === 0) {
    $cases = $x->xpath('//testcase') ?: [];
    $tests = count($cases);
    foreach ($cases as $tc) {
        if (isset($tc->failure)) { $failures++; }
        if (isset($tc->error))   { $errors++;   }
        if (isset($tc->skipped)) { $skipped++;  }
    }
}

$passed  = max(0, $tests - $failures - $errors - $skipped);
$hasFail = ($failures + $errors) > 0;
$labelSuffix = $variant !== '' ? ' (' . $variant . ')' : '';

// ── Badge 1: tests
$badgeTests = [
    'schemaVersion' => 1,
    'label'         => 'tests' . $labelSuffix,
    'message'       => $hasFail
                        ? sprintf('%d/%d passing', $passed, $tests)
                        : sprintf('%d tests', $tests),
    'color'         => $hasFail ? 'red' : 'brightgreen',
];

// ── Badge 2: assertions
$badgeAssertions = [
    'schemaVersion' => 1,
    'label'         => 'assertions' . $labelSuffix,
    'message'       => sprintf('%d', $assertions),
    'color'         => $hasFail ? 'red' : 'blue',
];

// ── Badge 3: combined
$badgeSuite = [
    'schemaVersion' => 1,
    'label'         => 'suite' . $labelSuffix,
    'message'       => $hasFail
                        ? sprintf('%d/%d · %d assertions', $passed, $tests, $assertions)
                        : sprintf('%d tests · %d assertions', $tests, $assertions),
    'color'         => $hasFail ? 'red' : 'brightgreen',
];

$enc = static fn(array $b): string =>
    json_encode($b, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$payload = [
    'files' => [
        "tests{$suffix}.json"      => ['content' => $enc($badgeTests)],
        "assertions{$suffix}.json" => ['content' => $enc($badgeAssertions)],
        "suite{$suffix}.json"      => ['content' => $enc($badgeSuite)],
    ],
];

echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);