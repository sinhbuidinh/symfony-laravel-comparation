#!/bin/sh
set -eu
case "$1" in symfony|laravel) ;; *) exit 2 ;; esac
docker compose exec -T "$1" sh -eu -c '
    composer validate --strict
    find . -type d \( -name vendor -o -path ./var -o -path ./storage -o -path ./bootstrap/cache \) -prune -o -name "*.php" -type f -exec php -l {} +
    composer format -- --test
    composer analyse
    composer coverage
'
