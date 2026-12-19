<?php

use App\Identity\Infrastructure\Security\AuthProvider;

return ['defaults' => ['guard' => AuthProvider::GUARD], 'guards' => [AuthProvider::GUARD => ['driver' => AuthProvider::GUARD]]];
