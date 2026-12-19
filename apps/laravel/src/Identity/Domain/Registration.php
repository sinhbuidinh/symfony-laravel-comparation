<?php

namespace App\Identity\Domain;

use App\Identity\Domain\Enum\StaffRole;
use InvalidArgumentException;

final readonly class Registration
{
    private const MIN_PASSWORD_BYTES = 12;

    public const MAX_PASSWORD_BYTES = 72;

    private function __construct(public string $email, public StaffRole $role, public ?int $mechanicId) {}

    public static function from(array $data): self
    {
        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;
        $role = is_string($data['role'] ?? null) ? StaffRole::tryFrom($data['role']) : null;
        $id = $data['mechanic_id'] ?? null;
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! is_string($password) || strlen($password) < self::MIN_PASSWORD_BYTES || strlen($password) > self::MAX_PASSWORD_BYTES || str_contains($password, "\0")
            || $role === null
            || ($role === StaffRole::Mechanic ? (! is_int($id) || $id < 1) : $id !== null)) {
            throw new InvalidArgumentException('Invalid account details.');
        }

        return new self(strtolower($email), $role, $id);
    }
}
