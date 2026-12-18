<?php

use App\Accounts;
use App\StaffRole;

require '/app/vendor/autoload.php';

try {
    $user = (new Accounts)->register([
        'email' => $argv[1] ?? null,
        'password' => rtrim(fgets(STDIN), "\r\n"),
        'role' => StaffRole::Admin->value,
    ], null);
    echo 'Created administrator '.$user['id'].PHP_EOL;
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
}
