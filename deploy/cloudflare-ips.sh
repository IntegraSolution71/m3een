#!/usr/bin/env bash
# Refreshes Cloudflare's address ranges (phase 9), for:
#   - nginx: which addresses may set CF-Connecting-IP (real visitor IP)
#   - ufw:   only Cloudflare may reach ports 80 and 443 (lock the origin)
# Run once at setup and weekly from cron (root):
#   17 4 * * 1  /opt/m3een/cloudflare-ips.sh && docker compose -f /opt/m3een/docker-compose.yml exec -T web nginx -s reload
set -euo pipefail
cd "$(dirname "$0")"

v4="$(curl -fsS https://www.cloudflare.com/ips-v4)"
v6="$(curl -fsS https://www.cloudflare.com/ips-v6)"
[ -n "$v4" ] && [ -n "$v6" ] || { echo "Could not fetch Cloudflare ranges"; exit 1; }

mkdir -p nginx
{
    echo "# Generated $(date -u +%FT%TZ) by cloudflare-ips.sh. Do not edit."
    for range in $v4 $v6; do echo "set_real_ip_from ${range};"; done
} > nginx/cloudflare-real-ip.conf.new
mv nginx/cloudflare-real-ip.conf.new nginx/cloudflare-real-ip.conf

if command -v ufw > /dev/null && [ "${SKIP_UFW:-0}" != 1 ]; then
    # Drop the previous Cloudflare rules, then allow the current ranges.
    ufw status numbered | grep -E 'cloudflare' | awk -F'[][]' '{print $2}' | sort -rn | while read -r n; do
        yes | ufw delete "$n" > /dev/null
    done
    for range in $v4 $v6; do
        ufw allow proto tcp from "$range" to any port 80,443 comment cloudflare > /dev/null
    done
fi
echo "Cloudflare ranges updated."
