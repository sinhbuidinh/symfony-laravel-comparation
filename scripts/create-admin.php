<?php

use App\Identity\Application\RegisterUser;
use App\Identity\Domain\Enum\StaffRole;

require '/app/vendor/autoload.php';

try {
    if (is_file('/app/bootstrap/app.php')) {
        $app = require '/app/bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $registration = $app->make(RegisterUser::class);
    } else {
        $kernel = new \App\Kernel('prod', false);
        $kernel->boot();
        $registration = $kernel->getContainer()->get(RegisterUser::class);
    }

    $user = $registration->register([
        'email' => $argv[1] ?? null,
        'password' => rtrim(fgets(STDIN), "\r\n"),
        'role' => StaffRole::Admin->value,
    ], null);
    echo 'Created administrator '.$user['id'].PHP_EOL;
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
}
