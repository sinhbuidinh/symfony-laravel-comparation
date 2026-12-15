#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
if [ "$#" -eq 0 ]; then
    set -- symfony laravel
fi
for app do
    case "$app" in
        symfony|laravel) ;;
        *) echo "Expected symfony or laravel" >&2; exit 1 ;;
    esac
    mkdir -p "apps/$app/vendor"
    MSYS_NO_PATHCONV=1 docker compose cp "$app:/app/vendor/." "./apps/$app/vendor"
done
