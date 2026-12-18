<?php

use App\AuthProvider;

return ['defaults' => ['guard' => AuthProvider::GUARD], 'guards' => [AuthProvider::GUARD => ['driver' => AuthProvider::GUARD]]];
