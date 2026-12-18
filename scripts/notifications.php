<?php

use App\NotificationCommand;
use App\NotificationWorker;

require '/app/vendor/autoload.php';

$db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
$db->exec("SET TIME ZONE 'UTC'");
$worker = new NotificationWorker($db);
$command = NotificationCommand::tryFrom($argv[1] ?? '');
switch ($command) {
    case NotificationCommand::Failed:
        echo json_encode($worker->failed(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
        exit;
    case NotificationCommand::Retry:
        exit($worker->retry($argv[2] ?? '') ? 0 : 1);
    case NotificationCommand::Reminders:
        echo $worker->reminders().PHP_EOL;
        exit;
    case NotificationCommand::Publish:
        while ($worker->publish()) {}
        exit;
    case NotificationCommand::Consume:
    case NotificationCommand::Work:
        break;
    default:
        exit("Use publish, consume, reminders, work, failed or retry UUID\n");
}

$url = getenv('EMAIL_PROVIDER_URL');
if (! $url) {
    throw new RuntimeException('Set EMAIL_PROVIDER_URL to an idempotent email endpoint');
}
$send = static function (array $message) use ($url): void {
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

if ($command === NotificationCommand::Consume) {
    while ($worker->consume($send)) {}
    exit;
}

$nextScan = 0;
while (true) {
    if (time() >= $nextScan) {
        $worker->reminders();
        $nextScan = time() + 60;
    }
    $published = $worker->publish();
    if (! $worker->consume($send) && ! $published) {
        sleep(1);
    }
}
