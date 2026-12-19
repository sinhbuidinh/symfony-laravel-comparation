<?php

namespace App\Notification\Infrastructure\Delivery;

use RuntimeException;

final class EmailProvider
{
    public function sender(): callable
    {
        $url = getenv('EMAIL_PROVIDER_URL');
        if (! $url) {
            throw new RuntimeException('Set EMAIL_PROVIDER_URL to an idempotent email endpoint');
        }

        return static function (array $message) use ($url): void {
            $request = curl_init($url);
            $headers = ['Content-Type: application/json', 'Idempotency-Key: '.$message['event_id']];
            if ($token = getenv('EMAIL_PROVIDER_TOKEN')) {
                $headers[] = 'Authorization: Bearer '.$token;
            }
            curl_setopt_array($request, [
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => json_encode($message, JSON_THROW_ON_ERROR),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ]);
            $result = curl_exec($request);
            $code = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
            if ($result === false || $code < 200 || $code >= 300) {
                throw new RuntimeException("Provider HTTP $code, curl error ".curl_errno($request));
            }
        };

    }
}
