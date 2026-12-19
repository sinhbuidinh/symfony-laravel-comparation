<?php

namespace App\Bootstrap\Http;

use PDO;
use Predis\Client;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

final class HealthController
{
    public function live(): JsonResponse
    {
        return new JsonResponse(['status' => HealthStatus::Live->value]);
    }

    public function ready(): JsonResponse
    {
        try {
            $db = new PDO(
                'pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE').';connect_timeout=2',
                getenv('DB_USERNAME'),
                getenv('DB_PASSWORD')
            );
            $db->query('SELECT 1');
            $redis = new Client([
                'host' => getenv('REDIS_HOST'),
                'database' => getenv('REDIS_DB'),
                'timeout' => 2,
                'read_write_timeout' => 2,
            ]);
            $redis->ping();
        } catch (Throwable) {
            return new JsonResponse(['status' => HealthStatus::Unavailable->value], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse(['status' => HealthStatus::Ready->value]);
    }
}
