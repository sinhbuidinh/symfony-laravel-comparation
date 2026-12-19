<?php

namespace App\Identity\Application;

use App\Identity\Domain\Registration;

final class AuthenticateUser
{
    public function __construct(private StaffStore $staff, private SessionStore $sessions, private Credentials $credentials) {}

    public function login(array $data): ?array
    {
        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! is_string($password) || strlen($password) > Registration::MAX_PASSWORD_BYTES || str_contains($password, "\0")) {
            return null;
        }

        $user = $this->staff->credentials(strtolower($email));
        if (! $this->credentials->verify($password, $user['password_hash'] ?? null) || ! $user) {
            $this->sessions->failedLogin($user['id'] ?? null);

            return null;
        }
        $token = $this->credentials->token();

        return ['token' => $token, 'expires_at' => $this->sessions->issue(hash('sha256', $token), $user['id'])];
    }
}
