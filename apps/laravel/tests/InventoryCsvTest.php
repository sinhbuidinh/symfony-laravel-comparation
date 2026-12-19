<?php

use App\Identity\Domain\Enum\StaffRole;
use App\Inventory\Application\Export\ExportInventory;
use App\Inventory\Application\Import\GetImportProgress;
use App\Inventory\Application\Import\ProcessInventoryChunk;
use App\Inventory\Infrastructure\Csv\CsvWriter;
use App\Inventory\Infrastructure\Persistence\ImportBatchRepository;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

require_once __DIR__.'/StaffFixture.php';

#[RunTestsInSeparateProcesses]
final class InventoryCsvTest extends TestCase
{
    use StaffFixture {
        tearDown as private clearSessions;
    }

    private ?int $mechanic = null;

    protected function tearDown(): void
    {
        $this->clearSessions();
        if ($this->mechanic !== null) {
            $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
            $db->prepare('DELETE FROM mechanics WHERE id=?')->execute([$this->mechanic]);
        }
    }

    public function test_csv(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $file = tmpfile();
        $path = stream_get_meta_data($file)['uri'];
        $request = function ($method, $route, $status, $role = StaffRole::Manager) use ($path) {
            $app = require dirname(__DIR__).'/bootstrap/app.php';
            $kernel = $app->make(Kernel::class);

            $files = $route === 'import-batches' ? ['file' => new UploadedFile($path, 'parts.csv', test: true)] : [];
            $request = Request::create('/api/'.$route, $method, [], [], $files, ['HTTP_AUTHORIZATION' => 'Bearer '.$this->session($role, $role === StaffRole::Mechanic ? $this->mechanic : null), 'HTTP_ACCEPT' => 'application/json']);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
            self::assertSame($status, $response->getStatusCode(), substr((string) $response->getContent(), 0, 500));

            return $response instanceof StreamedResponse ? $response : json_decode($response->getContent(), true);
        };
        $prefix = strtoupper(bin2hex(random_bytes(8)));
        $count = getenv('CSV_LARGE') ? 100000 : 501;
        try {
            $request('GET', 'inventory.csv', 403, StaffRole::Receptionist);
            $request('POST', 'import-batches', 403, StaffRole::Receptionist);
            foreach (['', "sku,name\n", "sku,name,unit\n"] as $bad) {
                file_put_contents($path, $bad);
                $request('POST', 'import-batches', 422);
            }
            // A bad record after a full staging chunk must roll back the whole upload.
            file_put_contents($path, "sku,name,unit\n".str_repeat("$prefix,Belt,pc\n", 500).str_repeat('x', 8193));
            $request('POST', 'import-batches', 422, StaffRole::Admin);
            self::assertSame(0, $db->query("SELECT count(*) FROM import_rows WHERE sku='$prefix'")->fetchColumn());
            ftruncate($file, 0);
            $db->prepare("INSERT INTO spare_parts(sku,name,unit) VALUES (?, 'Old','pc')")->execute([strtolower($prefix).'old']);
            rewind($file);
            fwrite($file, "sku,name,unit,active\n");
            for ($i = 1; $i <= $count; $i++) {
                fwrite($file, "$prefix$i,\"Belt, fan\",pc,false\n");
            }
            fwrite($file, ' '.strtolower($prefix)."1 ,Other,pc,true\n".$prefix."OLD,Old,pc,true\nbroken\n\"bad,quote,pc,true\n");
            fflush($file);
            $baseline = memory_get_usage(true);
            $batch = $request('POST', 'import-batches', 202);
            $id = $batch['id'];
            $route = "import-batches/$id";
            self::assertSame(0, $batch['last_processed_row']);
            self::assertSame($count + 4, $batch['total_rows']);
            $this->mechanic = $db->query("INSERT INTO mechanics(name) VALUES ('$prefix') RETURNING id")->fetchColumn();
            $request('POST', "$route/resume", 403, StaffRole::Mechanic);
            $db->exec("UPDATE import_batches SET worker_active=true, status='processing' WHERE id=$id");
            $lost = $request('GET', $route, 200, StaffRole::Admin);
            self::assertSame('interrupted', $lost['status']);
            self::assertSame(0, $lost['last_processed_row']);
            self::assertSame(500, $request('POST', "$route/resume", 200)['success_rows']);
            self::assertSame('processing', $request('GET', $route, 200)['status']);
            // Simulate a worker disappearing between commits by dropping its DB session.
            $session = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
            $session->query("SELECT pg_advisory_lock(-$id)");
            $session->exec("UPDATE import_batches SET worker_active=true WHERE id=$id");
            self::assertSame('processing', $request('GET', $route, 200)['status']);
            unset($session);
            $interrupted = $request('GET', $route, 200);
            self::assertSame('interrupted', $interrupted['status']);
            self::assertSame(500, $interrupted['last_processed_row']);
            self::assertSame(500, $interrupted['processed_rows']);
            $repository = new ImportBatchRepository;
            $worker = new ProcessInventoryChunk($repository);
            // Force the next insert to violate spare_parts.name NOT NULL.
            $db->exec("UPDATE import_rows SET name=NULL WHERE batch_id=$id AND row_number=501");
            try {
                $worker->processChunk($id);
                self::fail('Expected the chunk to roll back.');
            } catch (PDOException $e) {
                self::assertSame('23502', $e->getCode());
            }
            self::assertSame('interrupted', $db->query("SELECT status FROM import_batches WHERE id=$id")->fetchColumn());
            self::assertSame(500, (new GetImportProgress($repository))->progress($id)['last_processed_row']);
            $db->exec("UPDATE import_rows SET name='Belt, fan' WHERE batch_id=$id AND row_number=501");
            $result = $this->competingWorkers($db, $id);
            self::assertSame('completed', $result['status']);
            self::assertSame($count + 4, $result['last_processed_row']);
            self::assertSame($count, $result['success_rows']);
            self::assertSame(4, $result['failed_rows']);
            self::assertSame($result, $request('POST', "$route/resume", 200));
            self::assertSame(['duplicate_file', 'duplicate_database', 'invalid_fields', 'malformed_csv'],
                $db->query("SELECT error_payload FROM import_rows WHERE batch_id=$id AND status='failed' ORDER BY row_number")->fetchAll(PDO::FETCH_COLUMN));
            $response = $request('GET', 'inventory.csv', 200);
            self::assertInstanceOf(StreamedResponse::class, $response);
            if (getenv('CSV_LARGE')) {
                (new ExportInventory($repository, new CsvWriter))->export(fopen('/dev/null', 'w'));
                self::assertLessThan(32 * 1024 * 1024, memory_get_peak_usage(true) - $baseline);
            } else {
                ob_start();
                $response->sendContent();
                self::assertStringContainsString($prefix.'1,"Belt, fan",pc,false,0,0,0', ob_get_clean());
            }
        } finally {
            if (isset($id)) {
                $db->prepare('DELETE FROM import_batches WHERE id=?')->execute([$id]);
            }
            $db->exec("DELETE FROM inventory_balances WHERE spare_part_id IN (SELECT id FROM spare_parts WHERE upper(sku) LIKE '$prefix%')");
            $db->exec("DELETE FROM spare_parts WHERE upper(sku) LIKE '$prefix%'");
        }
    }

    private function competingWorkers(PDO $db, int $id): array
    {
        // Hold the batch until both CLI processes are queued for the same lock.
        $db->query("SELECT pg_advisory_lock(-$id)");
        $workers = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $process = proc_open([PHP_BINARY, '/scripts/import.php', (string) $id], [1 => ['pipe', 'w']], $pipes);
                $workers[] = [$process, $pipes[1]];
            }
            $deadline = microtime(true) + 10;
            do {
                usleep(20000);
                $waiting = $db->query("SELECT count(*) FROM pg_locks WHERE locktype='advisory'
                    AND NOT granted AND classid=4294967295 AND objid=4294967296-$id
                    AND database=(SELECT oid FROM pg_database WHERE datname=current_database())")->fetchColumn();
            } while ($waiting < 2 && microtime(true) < $deadline);
        } finally {
            $db->query("SELECT pg_advisory_unlock(-$id)");
        }
        $results = [];
        foreach ($workers as [$process, $output]) {
            $json = stream_get_contents($output);
            fclose($output);
            self::assertSame(0, proc_close($process));
            $results[] = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        }
        self::assertSame(2, $waiting);
        $batches = array_map(fn ($result) => array_diff_key($result, array_flip(['seconds', 'rows_per_second', 'peak_bytes', 'queries', 'retries'])), $results);
        self::assertSame($batches[0], $batches[1]);

        return $batches[0];
    }
}
