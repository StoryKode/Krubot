<?php
declare(strict_types=1);

/**
 * merge-junit.php — merges multiple JUnit XML files into ONE aggregate.
 *
 * Usage:   php merge-junit.php <output.xml> <input1.xml> [<input2.xml> ...]
 *
 * Structure produced (matches PHPUnit's wrapper convention so
 * badge-payload.php and inline summaries keep working unchanged):
 *
 *   <testsuites>
 *     <testsuite name="Krubot merged" tests="TOTAL" assertions="TOTAL" ...>
 *       <testsuite name="shard A">...</testsuite>
 *       <testsuite name="shard B">...</testsuite>
 *       ...
 *     </testsuite>
 *   </testsuites>
 *
 * Aggregate counts are ONLY on the wrapper — never double-counted.
 */

if ($argc < 3) {
    fwrite(STDERR, "Usage: php merge-junit.php <output.xml> <input...>" . PHP_EOL);
    exit(1);
}

$outputFile = $argv[1];
$inputFiles = array_slice($argv, 2);

$out = new DOMDocument('1.0', 'UTF-8');
$out->formatOutput = true;

$root = $out->createElement('testsuites');
$out->appendChild($root);

$wrapper = $out->createElement('testsuite');
$wrapper->setAttribute('name', 'Krubot merged');
$root->appendChild($wrapper);

$agg = [
    'tests'      => 0,
    'assertions' => 0,
    'failures'   => 0,
    'errors'     => 0,
    'skipped'    => 0,
    'time'       => 0.0,
];

$importedSuites = 0;
$importedFiles  = 0;

foreach ($inputFiles as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "skip missing: $file" . PHP_EOL);
        continue;
    }

    $src = new DOMDocument();
    if (!@$src->load($file)) {
        fwrite(STDERR, "skip invalid xml: $file" . PHP_EOL);
        continue;
    }

    $srcRoot = $src->documentElement;
    if ($srcRoot === null) {
        continue;
    }

    // Extract top-level <testsuite> nodes (wrapper or flat — both handled).
    $suites = [];
    if ($srcRoot->nodeName === 'testsuites') {
        foreach ($srcRoot->childNodes as $node) {
            if ($node instanceof DOMElement && $node->nodeName === 'testsuite') {
                $suites[] = $node;
            }
        }
    } elseif ($srcRoot->nodeName === 'testsuite') {
        $suites[] = $srcRoot;
    }

    foreach ($suites as $suite) {
        $imported = $out->importNode($suite, true);
        $wrapper->appendChild($imported);
        $importedSuites++;

        $agg['tests']      += (int)   $suite->getAttribute('tests');
        $agg['assertions'] += (int)   $suite->getAttribute('assertions');
        $agg['failures']   += (int)   $suite->getAttribute('failures');
        $agg['errors']     += (int)   $suite->getAttribute('errors');
        $agg['skipped']    += (int)   $suite->getAttribute('skipped');
        $agg['time']       += (float) $suite->getAttribute('time');
    }

    $importedFiles++;
}

// Aggregate counts ONLY on the wrapper — matches PHPUnit's own layout
$wrapper->setAttribute('tests',      (string) $agg['tests']);
$wrapper->setAttribute('assertions', (string) $agg['assertions']);
$wrapper->setAttribute('failures',   (string) $agg['failures']);
$wrapper->setAttribute('errors',     (string) $agg['errors']);
$wrapper->setAttribute('skipped',    (string) $agg['skipped']);
$wrapper->setAttribute('time',       sprintf('%.6f', $agg['time']));

$out->save($outputFile);

fwrite(STDERR, sprintf(
    "[merge-junit] files=%d suites=%d tests=%d assertions=%d failures=%d errors=%d skipped=%d time=%.2fs -> %s\n",
    $importedFiles,
    $importedSuites,
    $agg['tests'],
    $agg['assertions'],
    $agg['failures'],
    $agg['errors'],
    $agg['skipped'],
    $agg['time'],
    $outputFile
));

exit(0);