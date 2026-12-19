<?php

namespace App\Notification\Application;

interface Outbox
{
    public function reminders(): int;

    public function failed(): array;

    public function retry(string $id): bool;

    public function claim(bool $publish): ?array;

    public function fail(array $event, string $error, bool $terminal, int $delay): void;

    public function complete(array $event, bool $queued): void;

    public function queued(string $id): ?array;

    public function recipient(array $payload): string;

    public function enqueue(string $id, string $email, string $subject, string $body): void;

    public function reminderDue(array $payload): bool;
}
