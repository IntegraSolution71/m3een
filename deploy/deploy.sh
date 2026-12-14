#!/usr/bin/env bash
# Deploys one image tag on this server (phase 9). Run by the deploy workflow
# over SSH as the "deploy" user, or by hand:  ./deploy.sh <tag>
#
#   1. pull the app and web images for the tag
#   2. run migrations as m3een_migrator, in a one-off container that is the
#      only place the migrator password is ever given
#   3. make sure audit log partitions exist a year ahead and sync the
#      permission catalogue (also migrator)
#   4. restart web, app, worker, scheduler, ssr (and cloudflared on a
#      shared server) on the new images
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
# On a server shared with another site (docker-compose.shared.yml), nginx
# listens on a local port only and Cloudflare Tunnel carries the traffic.
HTTPS_PORT="$(grep -E '^M3EEN_LOCAL_HTTPS_PORT=' .env | cut -d= -f2- || true)"
HTTPS_PORT="${HTTPS_PORT:-443}"
SERVICES="web app worker scheduler ssr"
if grep -qE '^COMPOSE_FILE=.*docker-compose\.shared\.yml' .env; then
    [ -f docker-compose.shared.yml ] || { echo "docker-compose.shared.yml is missing in $(pwd)"; exit 1; }
    SERVICES="$SERVICES cloudflared"
fi
PREVIOUS="$(cat .deployed-tag 2>/dev/null || true)"
export M3EEN_IMAGE_TAG="$TAG"

echo "==> Pulling $TAG"
docker compose pull web app ssr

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
# Reference data (permission catalogue from config/m3een/permissions.php).
# Safe on every deploy; without it a fresh database cannot create academies.
migrate php artisan db:seed --class=PermissionCatalogSeeder --database=migrator --force

echo "==> Restarting the app"
docker compose up -d --remove-orphans $SERVICES

echo "==> Checking https://app.${ROOT_DOMAIN}/up through nginx"
ok=0
for _ in $(seq 1 30); do
    if curl -fsSk -o /dev/null --resolve "app.${ROOT_DOMAIN}:${HTTPS_PORT}:127.0.0.1" "https://app.${ROOT_DOMAIN}:${HTTPS_PORT}/up"; then
        ok=1; break
    fi
    sleep 2
done

if [ "$ok" != 1 ]; then
    echo "!! Health check failed for $TAG"
    if [ -n "$PREVIOUS" ] && [ "$PREVIOUS" != "$TAG" ]; then
        echo "==> Rolling back to $PREVIOUS (database migrations stay applied)"
        # A release from before SSR has no ssr image: stop SSR and let pages
        # render in the browser, which every page supports.
        docker compose stop ssr || true
        M3EEN_IMAGE_TAG="$PREVIOUS" docker compose up -d --remove-orphans ${SERVICES/ ssr/}
    fi
    exit 1
fi

echo "$TAG" > .deployed-tag
docker image prune -f --filter "until=168h" > /dev/null
echo "==> Deployed $TAG"
