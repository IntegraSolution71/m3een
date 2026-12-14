#!/bin/sh
# Container entrypoint for the app, worker and scheduler (phase 9).
#
# Builds Laravel's caches from the container's environment, then runs the
# command. Migrations are NOT run here: they need the migrator database
# role, which the running containers never get (docs/deployment.md).
set -eu

: "${FPM_MAX_CHILDREN:=16}"
: "${FPM_START_SERVERS:=4}"
: "${FPM_MIN_SPARE:=2}"
: "${FPM_MAX_SPARE:=6}"
export FPM_MAX_CHILDREN FPM_START_SERVERS FPM_MIN_SPARE FPM_MAX_SPARE

if [ -n "${DB_MIGRATOR_PASSWORD:-}" ] && [ "${M3EEN_ALLOW_MIGRATOR:-0}" != "1" ]; then
    echo "Refusing to start: DB_MIGRATOR_PASSWORD is set in a runtime container." >&2
    echo "Keep it out of the app's .env; deploy.sh passes it to the migrate step only." >&2
    exit 1
fi

php artisan config:cache --no-ansi -q
php artisan route:cache --no-ansi -q
php artisan view:cache --no-ansi -q
php artisan event:cache --no-ansi -q

exec "$@"
