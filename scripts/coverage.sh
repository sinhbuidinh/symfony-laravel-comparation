#!/bin/sh
set -eu

php -d extension=pcov.so -d pcov.directory=/app/src vendor/bin/phpunit \
    --fail-on-empty-test-suite --fail-on-warning --fail-on-risky \
    --coverage-filter src --coverage-text --coverage-clover /tmp/coverage.xml tests
php /scripts/check-coverage.php
