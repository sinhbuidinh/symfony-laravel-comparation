<?php

namespace App\Identity\Application;

interface Credentials
{
    public function hashPassword(string $password): string;

    public function verify(string $password, ?string $hash): bool;

    public function token(): string;
}
