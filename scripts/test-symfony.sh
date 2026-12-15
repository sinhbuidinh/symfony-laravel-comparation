#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
docker compose exec -T symfony composer test
docker compose exec -T symfony composer analyse
docker compose exec -T symfony composer format -- --test
