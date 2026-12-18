<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

final class HealthController
{
    public function live(): JsonResponse
    {
        return new JsonResponse(['status' => 'live']);
    }

    public function ready(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            Redis::connection()->command('ping');
        } catch (Throwable) {
            return new JsonResponse(['status' => 'unavailable'], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse(['status' => 'ready']);
    }
}
