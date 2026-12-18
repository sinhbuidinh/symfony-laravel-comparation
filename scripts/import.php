<?php

use App\InventoryCsv;

require 'vendor/autoload.php';

if (is_file('bootstrap/app.php')) {
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

$id = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
$csv = new InventoryCsv;
$batch = $id ? $csv->progress($id) : null;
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
    'queries' => $csv->queries,
    'retries' => $csv->retries,
], JSON_THROW_ON_ERROR).PHP_EOL;
