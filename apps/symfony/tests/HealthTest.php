<?php

use PHPUnit\Framework\TestCase;

final class HealthTest extends TestCase
{
    public function test_liveness(): void
    {
        self::assertSame('{"status":"live"}', file_get_contents('http://127.0.0.1:8000/health/live'));
    }

    public function test_readiness(): void
    {
        self::assertSame('{"status":"ready"}', file_get_contents('http://127.0.0.1:8000/health/ready'));
    }

    public function test_database_identity(): void
    {
        $pdo = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        self::assertSame('symfony:symfony', $pdo->query("SELECT current_database() || ':' || current_user")->fetchColumn());
    }
}
