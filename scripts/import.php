<?php

use App\Inventory\Application\Import\GetImportProgress;
use App\Inventory\Application\Import\ProcessInventoryChunk;

$container = require __DIR__.'/inventory-container.php';

$id = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
$csv = $container->get(ProcessInventoryChunk::class);
$batch = $id ? $container->get(GetImportProgress::class)->progress($id) : null;
if (!$batch) {
    fwrite(STDERR, "Supply an existing import batch ID.\n");
    exit(1);
}

$start = hrtime(true);
$before = $batch['processed_rows'];
$batch = $csv->processChunk($id, untilComplete: true) ?? throw new RuntimeException('Batch disappeared.');

$seconds = (hrtime(true) - $start) / 1e9;
echo json_encode($batch + [
    'seconds' => $seconds,
    'rows_per_second' => ($batch['processed_rows'] - $before) / max($seconds, 1e-9),
    'peak_bytes' => memory_get_peak_usage(true),
    'queries' => $csv->queries(),
    'retries' => $csv->retries,
], JSON_THROW_ON_ERROR).PHP_EOL;
