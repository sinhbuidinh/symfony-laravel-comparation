#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
docker compose exec -T laravel composer test
docker compose exec -T laravel composer analyse
docker compose exec -T laravel composer format -- --test
