<?php

use App\Notification\Presentation\Console\RunNotifications;

require '/app/vendor/autoload.php';

if (is_file('/app/bootstrap/app.php')) {
    $app = require '/app/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $runner = $app->make(RunNotifications::class);
} else {
    $kernel = new \App\Kernel('prod', false);
    $kernel->boot();
    $runner = $kernel->getContainer()->get(RunNotifications::class);
}

$runner->run($argv);
