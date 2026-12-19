<?php

namespace App\Identity\Application;

interface SessionStore
{
    public function failedLogin(?int $subject): void;

    public function issue(string $digest, int $userId): string;

    public function resolveHash(string $digest): ?array;

    public function revoke(string $digest): void;
}
