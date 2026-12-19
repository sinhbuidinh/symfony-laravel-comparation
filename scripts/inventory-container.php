<?php

require 'vendor/autoload.php';

if (is_file('bootstrap/app.php')) {
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    return $app;
}

$kernel = new App\Kernel('prod', false);
$kernel->boot();

return $kernel->getContainer();
