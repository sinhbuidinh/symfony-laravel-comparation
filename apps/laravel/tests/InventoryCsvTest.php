<?php

use App\InventoryCsv;
use App\StaffRole;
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
    use StaffFixture;

    public function test_csv(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $file = tmpfile();
        $path = stream_get_meta_data($file)['uri'];
        $request = function ($method, $route, $status, $role = StaffRole::Manager) use ($path) {
            $app = require dirname(__DIR__).'/bootstrap/app.php';
            $kernel = $app->make(Kernel::class);

            $files = $route === 'import-batches' ? ['file' => new UploadedFile($path, 'parts.csv', test: true)] : [];
            $request = Request::create('/api/'.$route, $method, [], [], $files, ['HTTP_AUTHORIZATION' => 'Bearer '.$this->session($role), 'HTTP_ACCEPT' => 'application/json']);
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
            $worker = new InventoryCsv;
            // Force the next insert to violate spare_parts.name NOT NULL.
            $db->exec("UPDATE import_rows SET name=NULL WHERE batch_id=$id AND row_number=501");
            try {
                $worker->processChunk($id);
                self::fail('Expected the chunk to roll back.');
            } catch (PDOException $e) {
                self::assertSame('23502', $e->getCode());
            }
            self::assertSame('interrupted', $db->query("SELECT status FROM import_batches WHERE id=$id")->fetchColumn());
            self::assertSame(500, $worker->progress($id)['last_processed_row']);
            $db->exec("UPDATE import_rows SET name='Belt, fan' WHERE batch_id=$id AND row_number=501");
            $result = $worker->processChunk($id, untilComplete: true);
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
                $worker->export(fopen('/dev/null', 'w'));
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
}
