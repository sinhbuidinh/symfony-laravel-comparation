<?php

namespace App\Identity\Application;

final class RevokeSession
{
    public function __construct(private SessionStore $sessions) {}

    public function revoke(string $token): void
    {
        $this->sessions->revoke(hash('sha256', $token));
    }
}
