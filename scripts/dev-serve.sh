#!/usr/bin/env bash
# Local PHP server with upload limits large enough for 30 MB documents.
# `php -d ... artisan serve` does not pass -d flags to the child `php -S`,
# so start the built-in server directly with Laravel's router.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8000}"
ROUTER="${ROOT}/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"

# The router expects public/ as the working directory, as with `artisan serve`.
cd "${ROOT}/public"
exec php \
    -d upload_max_filesize=32M \
    -d post_max_size=40M \
    -S "${HOST}:${PORT}" \
    "${ROUTER}"
