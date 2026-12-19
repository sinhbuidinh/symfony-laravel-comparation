<?php

use App\Bootstrap\Http\HealthStatus;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class HealthTest extends TestCase
{
    private function assertHealth(string $path, HealthStatus $status, int $code = 200): void
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $kernel = $app->make(Kernel::class);
        $request = Request::create('/health/'.$path);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        self::assertSame($code, $response->getStatusCode());
        self::assertSame(json_encode(['status' => $status->value]), $response->getContent());
    }

    public function test_liveness(): void
    {
        $this->assertHealth('live', HealthStatus::Live);
    }

    public function test_readiness(): void
    {
        $this->assertHealth('ready', HealthStatus::Ready);
    }

    public function test_readiness_when_database_is_unavailable(): void
    {
        putenv('DB_HOST=127.0.0.1');
        $_ENV['DB_HOST'] = $_SERVER['DB_HOST'] = '127.0.0.1';
        $this->assertHealth('ready', HealthStatus::Unavailable, 503);
    }

    public function test_liveness_without_dependencies(): void
    {
        foreach (['DB_HOST', 'REDIS_HOST'] as $host) {
            putenv($host.'=127.0.0.1');
            $_ENV[$host] = $_SERVER[$host] = '127.0.0.1';
        }
        $this->assertHealth('live', HealthStatus::Live);
    }

    public function test_readiness_when_redis_is_unavailable(): void
    {
        putenv('REDIS_HOST=127.0.0.1');
        $_ENV['REDIS_HOST'] = $_SERVER['REDIS_HOST'] = '127.0.0.1';
        $this->assertHealth('ready', HealthStatus::Unavailable, 503);
    }

    public function test_database_identity(): void
    {
        $pdo = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        self::assertSame('laravel:laravel', $pdo->query("SELECT current_database() || ':' || current_user")->fetchColumn());
    }
}
