#!/bin/sh
set -eu
composer install --no-interaction --prefer-dist --no-progress
if [ -f bootstrap/app.php ]; then
    mkdir -p bootstrap/cache storage/framework/views storage/logs
    php artisan migrate --force --no-interaction
else
    php bin/console cache:clear
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
fi
exec php -S 0.0.0.0:8000 public/index.php
