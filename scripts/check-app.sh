#!/bin/sh
set -eu
case "$1" in symfony|laravel) ;; *) exit 2 ;; esac
docker compose exec -T "$1" sh -eu -c '
    composer validate --strict
    find . -type d \( -name vendor -o -path ./var -o -path ./storage -o -path ./bootstrap/cache \) -prune -o -name "*.php" -type f -exec php -l {} +
    composer format -- --test
    composer analyse
    mkdir -p /tmp/coverage-ini
    printf "extension=pcov.so\npcov.directory=/app/src\n" > /tmp/coverage-ini/pcov.ini
    PHP_INI_SCAN_DIR=:/tmp/coverage-ini php vendor/bin/phpunit \
        --fail-on-empty-test-suite --fail-on-warning --fail-on-risky \
        --coverage-filter src --coverage-text --coverage-clover /tmp/coverage.xml tests
'
docker compose exec -T "$1" php < scripts/check-coverage.php
