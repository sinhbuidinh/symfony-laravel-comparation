<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Application\Credentials;

final class NativeCredentials implements Credentials
{
    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public function verify(string $password, ?string $hash): bool
    {
        return password_verify($password, $hash ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
    }

    public function token(): string
    {
        return bin2hex(random_bytes(32));
    }
}
