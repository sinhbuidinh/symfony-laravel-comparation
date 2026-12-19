<?php

namespace App\Bootstrap\Http;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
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
            DB::select('SELECT 1');
            Redis::connection()->command('ping');
        } catch (Throwable) {
            return new JsonResponse(['status' => HealthStatus::Unavailable->value], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse(['status' => HealthStatus::Ready->value]);
    }
}
