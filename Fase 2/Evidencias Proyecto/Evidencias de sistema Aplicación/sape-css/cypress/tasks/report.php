<?php

declare(strict_types=1);

$totals = ['Aprobadas' => 0, 'Fallidas' => 0, 'Omitidas' => 0];
$failed = [];
foreach (glob(__DIR__.'/../results/*/junit-*.xml') ?: [] as $path) {
    $report = simplexml_load_file($path, SimpleXMLElement::class, LIBXML_NONET);
    if ($report === false) {
        continue;
    }

    foreach ($report->xpath('//testcase') ?: [] as $test) {
        if (isset($test->failure) || isset($test->error)) {
            $totals['Fallidas']++;
            $name = (string) $test['name'];
            if (preg_match('/\b(?:E2E|CYP-[A-Z]+)-\d{3}\b/', $name)) {
                $failed[] = preg_replace('/[\x00-\x1f<>]/u', ' ', $name);
            }
        } elseif (isset($test->skipped)) {
            $totals['Omitidas']++;
        } else {
            $totals['Aprobadas']++;
        }
    }
}

echo "### Cypress en Chrome\n\n";
foreach ($totals as $status => $count) {
    echo "- $status **$count**\n";
}
if ($failed !== []) {
    echo "\n#### Casos con fallas\n\n";
    foreach ($failed as $name) {
        echo "- $name\n";
    }
}
