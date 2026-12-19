<?php

$container = require __DIR__.'/inventory-container.php';
$db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
$file = tmpfile();
$prefix = strtoupper(bin2hex(random_bytes(12)));
fwrite($file, "sku,name,unit\n");
for ($i = 1; $i <= 100000; ++$i) {
    fwrite($file, "$prefix$i,Belt,pc\n");
}
fflush($file);
$batch = $container->get(App\Inventory\Application\Import\UploadInventory::class)->upload(stream_get_meta_data($file)['uri'], 'benchmark.csv');
$id = $batch['id'];
try {
    passthru("php /scripts/import.php $id", $code);
    if ($code) {
        throw new RuntimeException('Import failed.');
    }
    memory_reset_peak_usage();
    $base = memory_get_usage();
    $container->get(App\Inventory\Application\Export\ExportInventory::class)->export(fopen('/dev/null', 'wb'));
    echo 'Export additional peak bytes ', memory_get_peak_usage() - $base, PHP_EOL;
} finally {
    $db->prepare('DELETE FROM import_batches WHERE id=?')->execute([$id]);
    $db->exec("DELETE FROM inventory_balances WHERE spare_part_id IN (SELECT id FROM spare_parts WHERE sku LIKE '$prefix%')");
    $db->exec("DELETE FROM spare_parts WHERE sku LIKE '$prefix%'");
}
