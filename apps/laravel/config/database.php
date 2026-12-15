<?php

return [
    'default' => 'pgsql',
    'migrations' => ['table' => 'migrations'],
    'connections' => [
        'pgsql' => [
            'driver' => 'pgsql',
            'host' => env('DB_HOST'),
            'database' => env('DB_DATABASE'),
            'username' => env('DB_USERNAME'),
            'password' => env('DB_PASSWORD'),
        ],
    ],
    'redis' => [
        'client' => 'predis',
        'default' => [
            'host' => env('REDIS_HOST'),
            'database' => env('REDIS_DB'),
            'timeout' => 2,
            'read_write_timeout' => 2,
        ],
    ],
];
