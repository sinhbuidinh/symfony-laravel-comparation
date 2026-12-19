<?php

namespace App\Identity\Application;

use App\Identity\Domain\Registration;

interface StaffStore
{
    public function create(Registration $registration, string $hash, ?int $actor): array;

    public function credentials(string $email): ?array;
}
