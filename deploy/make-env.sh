#!/usr/bin/env bash
# Builds /opt/m3een/.env from an env template, filling the secrets from
# /opt/m3een/secrets so they are never typed or shown:
#
#   DB_PASSWORD              <- secrets/app_password
#   CLOUDFLARE_TUNNEL_TOKEN  <- secrets/tunnel_token (shared server only)
#   APP_KEY                  <- new random key, only if the template has none
#
# Usage (as root or deploy, in /opt/m3een):  ./make-env.sh <template>
# Refuses to overwrite an existing .env (the APP_KEY in it must be kept).
set -euo pipefail
cd "$(dirname "$0")"

TEMPLATE="${1:?usage: make-env.sh <env template>}"
[ -f "$TEMPLATE" ] || { echo "$TEMPLATE not found"; exit 1; }
[ -e .env ] && { echo ".env already exists; move it away first if you really mean to rebuild it"; exit 1; }
[ -s secrets/app_password ] || { echo "secrets/app_password is missing"; exit 1; }

umask 077
tmp="$(mktemp .env.XXXXXX)"
trap 'rm -f "$tmp"' EXIT

set_value() { # key, value: replace the line "key=..." (value never echoed)
    KEY="$1" VALUE="$2" python3 -c '
import os, sys
k, v = os.environ["KEY"], os.environ["VALUE"]
p = sys.argv[1]
lines = open(p).read().split("\n")
hit = False
for i, line in enumerate(lines):
    if line.startswith(k + "="):
        lines[i] = k + "=" + v
        hit = True
if not hit:
    sys.exit(k + " is not in the template")
open(p, "w").write("\n".join(lines))
' "$tmp"
}

cp "$TEMPLATE" "$tmp"
set_value DB_PASSWORD "$(cat secrets/app_password)"
if grep -q '^CLOUDFLARE_TUNNEL_TOKEN=' "$tmp"; then
    [ -s secrets/tunnel_token ] || { echo "secrets/tunnel_token is missing"; exit 1; }
    set_value CLOUDFLARE_TUNNEL_TOKEN "$(cat secrets/tunnel_token)"
fi
if grep -q '^APP_KEY=$' "$tmp"; then
    set_value APP_KEY "base64:$(openssl rand -base64 32)"
fi

chmod 600 "$tmp"
mv "$tmp" .env
trap - EXIT
[ "$(id -u)" = 0 ] && id deploy >/dev/null 2>&1 && chown deploy:deploy .env
echo "Wrote $(pwd)/.env (600). Secrets were filled from secrets/ and not shown."
