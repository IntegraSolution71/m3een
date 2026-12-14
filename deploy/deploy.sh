#!/usr/bin/env bash
# Deploys one image tag on this server (phase 9). Run by the deploy workflow
# over SSH as the "deploy" user, or by hand:  ./deploy.sh <tag>
#
#   1. pull the app and web images for the tag
#   2. run migrations as m3een_migrator, in a one-off container that is the
#      only place the migrator password is ever given
#   3. make sure audit log partitions exist a year ahead (also migrator)
#   4. restart web, app, worker, scheduler on the new images
#   5. check /up through nginx; on failure put the previous tag back
#
# Migrations are not rolled back automatically. Write them so the previous
# release still runs on the new schema (add first, remove in a later release).
set -euo pipefail

TAG="${1:?usage: deploy.sh <image tag>}"
cd "$(dirname "$0")"

[ -f .env ] || { echo ".env is missing in $(pwd)"; exit 1; }
[ -s secrets/migrator_password ] || { echo "secrets/migrator_password is missing"; exit 1; }
if grep -q '^DB_MIGRATOR_PASSWORD=..*' .env; then
    echo "DB_MIGRATOR_PASSWORD must not be in .env (runtime containers would get it)"; exit 1
fi

ROOT_DOMAIN="$(grep -E '^M3EEN_ROOT_DOMAIN=' .env | cut -d= -f2-)"
PREVIOUS="$(cat .deployed-tag 2>/dev/null || true)"
export M3EEN_IMAGE_TAG="$TAG"

echo "==> Pulling $TAG"
docker compose pull web app

echo "==> Starting the database"
docker compose up -d --wait postgres

migrate() {
    docker compose run --rm --no-deps \
        -e M3EEN_ALLOW_MIGRATOR=1 \
        -e DB_MIGRATOR_PASSWORD="$(cat secrets/migrator_password)" \
        app "$@"
}

echo "==> Migrating"
migrate php artisan migrate --database=migrator --force
migrate php artisan m3een:audit-partitions --months=12 --database=migrator

echo "==> Restarting the app"
docker compose up -d --remove-orphans web app worker scheduler

echo "==> Checking https://app.${ROOT_DOMAIN}/up through nginx"
ok=0
for _ in $(seq 1 30); do
    if curl -fsSk -o /dev/null --resolve "app.${ROOT_DOMAIN}:443:127.0.0.1" "https://app.${ROOT_DOMAIN}/up"; then
        ok=1; break
    fi
    sleep 2
done

if [ "$ok" != 1 ]; then
    echo "!! Health check failed for $TAG"
    if [ -n "$PREVIOUS" ] && [ "$PREVIOUS" != "$TAG" ]; then
        echo "==> Rolling back to $PREVIOUS (database migrations stay applied)"
        M3EEN_IMAGE_TAG="$PREVIOUS" docker compose up -d --remove-orphans web app worker scheduler
    fi
    exit 1
fi

echo "$TAG" > .deployed-tag
docker image prune -f --filter "until=168h" > /dev/null
echo "==> Deployed $TAG"
