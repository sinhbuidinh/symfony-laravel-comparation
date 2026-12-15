#!/bin/sh
set -eu
check() {
    actual=$(curl -sS --max-time 6 -w '%{http_code}' "$base/health/$1")
    expected="{\"status\":\"$2\"}$3"
    if [ "$actual" != "$expected" ]; then
        echo "$base/health/$1 expected $expected, got $actual" >&2
        exit 1
    fi
}
for base in "${SYMFONY_URL:-http://127.0.0.1:8080}" "${LARAVEL_URL:-http://127.0.0.1:8081}"; do
    check live live 200
    if [ "${1:-}" = "--unavailable" ]; then
        check ready unavailable 503
    else
        check ready ready 200
    fi
done
