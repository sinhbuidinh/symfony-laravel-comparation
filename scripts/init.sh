#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
umask 077
set -C
docker run --rm php:8.4-cli-alpine php -r '
foreach (["SYMFONY_DB_PASSWORD", "LARAVEL_DB_PASSWORD", "RABBITMQ_PASSWORD"] as $key) {
    echo $key."=".bin2hex(random_bytes(24)).PHP_EOL;
}
echo "LARAVEL_APP_KEY=base64:".base64_encode(random_bytes(32)).PHP_EOL;
' > .env
