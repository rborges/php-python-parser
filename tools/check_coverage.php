<?php

/**
 * Fails when the line coverage of a Clover report is below the minimum.
 *
 * Usage: php tools/check_coverage.php build/clover.xml 90
 */

declare(strict_types=1);

/** @var list<string> $argv */
$report = simplexml_load_file($argv[1] ?? '');
$metrics = $report === false ? null : ($report->xpath('/coverage/project/metrics') ?: [])[0] ?? null;
$total = (int) ($metrics['statements'] ?? 0);
if ($total === 0) {
    echo "No coverage in the report\n";
    exit(1);
}
$percent = 100 * (int) ($metrics['coveredstatements'] ?? 0) / $total;
printf("%.2f%% of %d lines covered\n", $percent, $total);
exit($percent < (float) ($argv[2] ?? 90) ? 1 : 0);
