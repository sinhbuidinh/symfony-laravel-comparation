<?php

declare(strict_types=1);

$minimum = 80;
$report = simplexml_load_file('/tmp/coverage.xml');
$metrics = $report->project->metrics ?? null;
$total = (int) ($metrics['statements'] ?? 0);
$covered = (int) ($metrics['coveredstatements'] ?? 0);

if ($total <= 0 || $covered < 0 || $covered > $total) {
    fwrite(STDERR, "Missing or invalid line coverage data.\n");
    exit(1);
}

printf("Line coverage: %d/%d (%.2f%%), minimum %d%%\n", $covered, $total, 100 * $covered / $total, $minimum);
exit($covered * 100 >= $minimum * $total ? 0 : 1);
