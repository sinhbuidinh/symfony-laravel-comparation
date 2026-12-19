<?php

namespace App\Identity\Application;

use App\Identity\Domain\Registration;

final class RegisterUser
{
    public function __construct(private StaffStore $staff, private Credentials $credentials) {}

    public function register(array $data, ?int $actor): array
    {
        $registration = Registration::from($data);

        return $this->staff->create($registration, $this->credentials->hashPassword($data['password']), $actor);
    }
}
