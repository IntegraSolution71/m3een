# Deployment (phase 9)

How M3een runs on Hostinger VPS servers: production on **KVM 4**, staging on **KVM 2**, the same Docker Compose setup
on both, Cloudflare in front, Bunny Stream for video, an S3-compatible bucket for academy files, and off-site
PostgreSQL backups. Every step below that needs an account or a server is marked **(you)**.

> Status (14 December 2026): staging runs on `srv2146438` in pre-launch mode on m3een.io (see "Pre-launch staging on
> m3een.io" below): local files, test video, no off-site backup yet. Production has not been set up. The restore drill and
> the bucket-based setup below have not been run yet.

## The pieces

```
visitors ─▶ Cloudflare (DNS, TLS, WAF, Cloudflare for SaaS custom hostnames)
              │ HTTPS, Cloudflare ranges only (ufw)
              ▼
        ┌──────────── VPS (Docker Compose, /opt/m3een) ─────────────┐
        │ web (nginx) ─▶ app (PHP-FPM)                              │
        │                worker   (queue:work)                      │
        │                scheduler (schedule:work)                  │
        │                ssr      (Node, server-side rendering)    │
        │ postgres 16 ── pgBackRest ── WAL + backups ─▶ off-site S3 │
        └───────────────────────────────────────────────────────────┘
   academy files ─▶ S3-compatible bucket      lesson video ─▶ Bunny Stream
```

| File                                  | What it is                                                                                  |
| ------------------------------------- | ------------------------------------------------------------------------------------------- |
| `Dockerfile`                          | One build, targets `app` (PHP 8.3 FPM), `web` (nginx + built assets) and `ssr` (Node SSR).  |
| `docker/php/*`                        | PHP and FPM settings (pool size from the environment), entrypoint that caches config.       |
| `docker/nginx/*`                      | nginx: HTTPS origin, real visitor IP from Cloudflare only, only `index.php` runs.           |
| `docker/postgres/Dockerfile`, `.conf` | PostgreSQL 16 with pgBackRest; creates the database roles on first start.                   |
| `deploy/docker-compose.yml`           | The services. Same file for production and staging; sizes come from `.env`.                 |
| `deploy/*.env.example`                | Production (KVM 4) and staging (KVM 2) settings to copy to `/opt/m3een/.env`.               |
| `deploy/deploy.sh`                    | Pull, migrate as the migrator role, restart, health check, roll back the images on failure. |
| `deploy/backup.sh`                    | pgBackRest base backups and checks.                                                         |
| `deploy/cloudflare-ips.sh`            | Cloudflare ranges for nginx and the firewall.                                               |
| `.github/workflows/deploy.yml`        | Builds images after the tests pass on `main`, deploys staging; production by hand.          |

### Why the database password split matters

The app runs as `m3een_app`, which cannot bypass row-level security. Migrations need `m3een_migrator`, which owns the
schema and could switch RLS off. So:

- `/opt/m3een/.env` holds the **app** password only. The containers refuse to start if `DB_MIGRATOR_PASSWORD` is set.
- `/opt/m3een/secrets/migrator_password` is read by `deploy.sh` and passed to the one-off migrate container only.

### Drivers

Sessions, cache and queue use the **database** drivers, the ones the whole test suite runs on. That is enough for
launch on one server. Redis can be added later for the queue and cache without code changes.

## One-time setup

### 1. Domains and Cloudflare (you)

1. Add `m3een.io` to Cloudflare. DNS (proxied, orange cloud): `app`, `admin`, `*` (academies) and `customers`
   (the CNAME target academies point their own domains at), all to the production server's IP.
2. SSL/TLS mode **Full (strict)**. Create a **Cloudflare Origin CA certificate** for `m3een.io` and `*.m3een.io`
   and save it on the server as `/opt/m3een/tls/origin.pem` and `/opt/m3een/tls/origin.key` (chmod 600).
3. **Cloudflare for SaaS** (custom hostnames for academies' own domains): enable it on the zone, set the fallback
   origin to `customers.m3een.io`, and create an API token with _SSL and Certificates: Edit_ on the zone. Put the
   token and zone id in `.env` (`CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ZONE_ID`, `M3EEN_SSL_PROVIDER=cloudflare`).
   Check Cloudflare's current guide for how origin certificates are validated for custom hostnames before the first
   academy connects a domain; I could not confirm it here.
4. Optional, recommended: **Authenticated Origin Pulls**. Download Cloudflare's origin-pull CA to
   `/opt/m3een/tls/origin-pull-ca.pem` and create `/opt/m3een/tls/origin-pull.conf` with
   `ssl_client_certificate /etc/nginx/tls/origin-pull-ca.pem; ssl_verify_client on;` (nginx includes it if present).
5. WAF: turn on the managed rules and add a rate rule for `/login`, `/forgot-password` and `/two-factor-challenge`.
6. Staging uses its **own domain** (for example `m3een-staging.com`), not a subdomain of `m3een.io`: academies need
   `*.<root>` certificates, and a separate domain keeps cookies apart.

### 2. Storage and video (you)

- **Academy files:** a private S3-compatible bucket (for example Cloudflare R2) per environment, with a key limited
  to that bucket. `M3EEN_FILES_DISK=s3` and the `AWS_*` values in `.env`.
- **Backups:** a second bucket at a **different provider** from the files bucket and from Hostinger (for example
  Backblaze B2 or AWS S3), with a key that can write only there. Turn on object versioning or object lock if the
  provider has it, so a stolen server key cannot erase the backups.
- **Bunny Stream:** one library per environment with token authentication on; webhook URL
  `https://app.m3een.io/webhooks/video`; keys in `.env` (`BUNNY_STREAM_*`).

### 3. The server (you, once per server)

On a fresh Ubuntu 24.04 VPS:

```bash
# Docker Engine and the compose plugin: follow docs.docker.com/engine/install/ubuntu
adduser --disabled-password deploy && usermod -aG docker deploy
install -d -o deploy -g deploy -m 750 /opt/m3een /opt/m3een/secrets /opt/m3een/tls /opt/m3een/nginx

# SSH: keys only; allow port 22 from your own addresses only
ufw default deny incoming && ufw allow from <your IP> to any port 22 && ufw enable

# Secrets: letters and digits only (they are written into SQL by the init script)
cd /opt/m3een
for s in postgres_password migrator_password app_password; do openssl rand -hex 24 > secrets/$s; done
# 644, not 600: Docker mounts these files into the postgres container as they are, and its
# postgres user must read them. The secrets directory (750, deploy) keeps other host users out.
chmod 644 secrets/* && chown deploy secrets/*

# Settings
cp production.env.example .env   # or staging.env.example; fill it in
#   DB_PASSWORD = contents of secrets/app_password
#   APP_KEY     = output of: docker run --rm --entrypoint php ghcr.io/integrasolution71/m3een-app:<tag> artisan key:generate --show
#   BACKUP_CIPHER_PASS = openssl rand -base64 48  (keep a copy in your password manager)
chmod 600 .env

# Cloudflare ranges for nginx and the firewall (also weekly from cron, see the script)
./cloudflare-ips.sh
```

The first `deploy.sh` run creates the database and the three roles (`docker/postgres/init-roles.sh`). Then create the
backup stanza once: `./backup.sh stanza`.

Copy `docker-compose.yml` (and `docker-compose.shared.yml` on a shared server), `deploy.sh`, `backup.sh`, `cloudflare-ips.sh` and the env example from `deploy/` the first
time; the workflow copies the scripts on every deployment after that.

### 4. GitHub (you)

1. Settings → Environments: create `staging` and `production`. On `production`, add yourself as a **required
   reviewer** and limit it to the `main` branch.
2. In each environment: variable `DEPLOY_HOST` (server IP or name), optional `DEPLOY_USER` (default `deploy`);
   secrets `DEPLOY_SSH_KEY` (a key only for deployments, its public half in `~deploy/.ssh/authorized_keys`),
   `DEPLOY_KNOWN_HOSTS` (`ssh-keyscan <host>` output, checked against the server console) and `GHCR_READ_TOKEN`
   (a token with `read:packages`, so the server can pull the private images).
3. Until `DEPLOY_HOST` is set, the workflow builds the images and stops with a notice: nothing is deployed.

### Sharing a server with another site

Staging runs on `srv2146438` (Hostinger KVM 2: 2 vCPU, 8 GB RAM, 100 GB), which also serves the live **3iada.net**.
On 2026-12-14 (read-only check) it ran: **Caddy** on ports 80/443 with its own certificates, proxying `www.3iada.net`
to a Next.js service (`3iada.service`, port 3000, user `app3iada`, `/opt/3iada`); **MongoDB** on 127.0.0.1:27017; ufw
allowing only SSH, 80 and 443. No Docker, no control panel. Memory used about 1 GB of 7.8 GB, disk 9.9 GB of 96 GB,
load near zero. Port 8443 and `172.31.250.0/24` were free. Ubuntu reported "system restart required": plan any reboot
with 3iada's owner, never as part of M3een work. Nothing below may interrupt 3iada.

How M3een fits in (`deploy/docker-compose.shared.yml`, settings in `deploy/staging-shared.env.example`):

- **No public ports.** Ports 80 and 443 stay with 3iada's web server. M3een's nginx listens on `127.0.0.1:8443` only,
  for the deploy health check. Visitors reach M3een through **Cloudflare Tunnel**: the `cloudflared` container makes an
  outbound connection to Cloudflare, so no firewall rule and no change to 3iada's web server is needed.
- **Own Docker network** on a fixed subnet (`M3EEN_BACKEND_SUBNET`, default `172.31.250.0/24`) that must not overlap
  3iada's networks. PostgreSQL is not published, so it cannot clash with another database on port 5432.
- **Memory caps** add up to about 4.5 GB at most (app 1.5 GB, worker 512 MB, scheduler 512 MB, web 256 MB,
  cloudflared 128 MB, PostgreSQL 1.5 GB). The other site keeps at least 3.5 GB.

Before the first deployment, run the read-only `vps-check.sh` (in the project files) and confirm that: port 8443 is
free, the subnet is unused, there is no control panel managing Docker or the firewall, and the server has enough free
memory.

Differences from the fresh-server steps above:

1. **Do not run the `ufw` line.** `ufw default deny incoming` would block 3iada's visitors. Leave the firewall as it
   is; M3een needs no inbound port.
2. Install Docker Engine (it is not on this server yet). Installing it adds its own firewall chains but does not touch
   Caddy, Node or MongoDB. M3een publishes only `127.0.0.1:8443`, so Docker's habit of bypassing ufw opens nothing.
   Do not add `ufw allow` rules for M3een.
3. Skip `cloudflare-ips.sh`: in tunnel mode nginx trusts only the tunnel container.
4. Use `staging-shared.env.example` as `.env`; it sets `COMPOSE_FILE` so every `docker compose` command and
   `deploy.sh` include the shared file and start `cloudflared`.
5. In Cloudflare (Zero Trust → Networks → Tunnels), create a tunnel, put its token in `CLOUDFLARE_TUNNEL_TOKEN`, and add
   public hostnames for `app.`, `admin.` and `*.` of the staging domain, each pointing to `https://web:443` with
   "No TLS Verify" on (the hop stays inside the Docker network). Check in Cloudflare's current documentation that
   wildcard hostnames and Cloudflare for SaaS custom hostnames work through a tunnel on your plan; this was not checked
   against their site.

Alternative without a tunnel: add a `staging-domain` site block to `/etc/caddy/Caddyfile` that proxies to
`https://127.0.0.1:8443` and run `systemctl reload caddy` (a graceful reload, no downtime). This edits 3iada's web
server config, so the tunnel is the default.

Nothing in this setup restarts the server, changes its OS, or touches `/etc/nginx`, `/etc/apache2` or 3iada's files.
Do not use hPanel's **Change OS** or **Reboot** on this server for M3een work.

#### Pre-launch staging on m3een.io (current setup)

Decided 2026-12-14: until launch, staging runs directly on **m3een.io** (`app.`, `admin.`, `<slug>.m3een.io`) on
`srv2146438`, with test data only. Before the public launch, wipe it and move testing to `staging.m3een.io` or a
second domain.

- Cloudflare tunnel `m3een-staging-srv2146438` has routes `app.m3een.io`, `admin.m3een.io` and `*.m3een.io` →
  `https://web:443`, with certificate verification off and "Match SNI to host" on. Cloudflare created the DNS records.
  The apex `m3een.io` and `www` still point at Hostinger's parking page.
- No bucket, mail provider or Bunny library exists yet, so `.env` comes from `deploy/staging-m3een-io.env.example`:
  files on the server (`files` volume), mail to the log, fake video, and **no off-site database backup**
  (`deploy/docker-compose.prelaunch.yml` turns WAL archiving off). Drop the pre-launch file from `COMPOSE_FILE` once
  the buckets exist.
- `deploy/make-env.sh staging-m3een-io.env.example` (in `/opt/m3een`) writes `.env` and fills `DB_PASSWORD`, the
  tunnel token and a new `APP_KEY` from `secrets/` without showing them. It refuses to overwrite an existing `.env`.
- nginx needs `tls/origin.pem` and `tls/origin.key`. Behind the tunnel a self-signed pair is enough (verification is
  off for the hop inside the Docker network); a Cloudflare Origin CA certificate can replace it later.
- The images on GHCR are public (checked 2026-12-14 with an anonymous pull token), so no `docker login` is needed.
- First deployment done 2026-12-14 (tag `1b5a175…`): all containers healthy, 3iada.net still answering 200, about
  230 MB used by M3een at idle. It failed once first because the secret files were mode 600 (postgres could not read
  them; fixed above) and left a half-initialised database volume, which had to be removed before the retry.
- `docker compose` commands typed by hand need the running tag:
  `export M3EEN_IMAGE_TAG=$(cat .deployed-tag)` first (deploy.sh sets it itself).

## Deploying

- **Staging:** automatic. Every push to `main` runs the tests; when they pass, `deploy` builds
  `ghcr.io/integrasolution71/m3een-app:<sha>` and `-web:<sha>` and runs `deploy.sh <sha>` on staging.
- **Production:** Actions → deploy → Run workflow → environment `production`, tag = the commit SHA that is running on
  staging. A reviewer approves; then the same `deploy.sh` runs on production.
- **Pull requests** that change the Dockerfile or deployment files only build the images, as a check.

`deploy.sh` stops before touching anything if `.env` or the migrator secret is missing, or if `.env` contains the
migrator password. On a failed health check it puts the previous images back; **migrations are not rolled back**, so
write them to work with the previous release (add columns first, remove them a release later).

Rolling back by hand: `M3EEN_IMAGE_TAG=<previous sha> docker compose up -d web app worker scheduler` in `/opt/m3een`
(`.deployed-tag` holds the current one).

## Scheduler and queue

The `scheduler` container runs `schedule:work`, which runs `routes/console.php`:

| Job                                                 | When             |
| --------------------------------------------------- | ---------------- |
| `m3een:domains-check`                               | every 5 minutes  |
| `m3een:live-reminders`                              | every 5 minutes  |
| `m3een:payments-reconcile`                          | every 10 minutes |
| `m3een:payments-reconcile --verify-paid`            | daily 03:30      |
| `m3een:billing-run`                                 | hourly           |
| `m3een:messages-release` (SMS held for quiet hours) | every 5 minutes  |
| `m3een:webhooks-retry` (academy webhooks)           | every minute     |
| `m3een:membership-reminders`                        | daily 09:00      |
| `m3een:at-risk-digest`                              | Sunday 08:00     |
| `m3een:parent-summaries` (AI, opt-in)               | Thursday 18:00   |
| `auth:clear-resets`, `queue:prune-failed`           | daily            |
| heartbeat ping (when `M3EEN_HEARTBEAT_URL` is set)  | every 5 minutes  |

Optional services read from `.env` (empty or `none` turns them off): `M3EEN_AI_PROVIDER` and `M3EEN_ANTHROPIC_API_KEY`
(AI features), `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` (Continue with Google), `BUNNY_STREAM_CDN_HOST` (lesson
captions for transcripts). Secret values are pasted on the server by the operator.

Times are in the app's time zone (`config/app.php`, UTC unless changed). `m3een:audit-partitions` needs the migrator
role, so `deploy.sh` runs it on every deployment (12 months ahead) instead of the scheduler.

The `worker` container runs `queue:work` (mail, notifications, domain checks) and restarts itself every hour.

## Backups

- PostgreSQL archives every WAL segment to the backup bucket as it is written (`archive_command`, at least every 5
  minutes via `archive_timeout`), encrypted (AES-256) and compressed by pgBackRest.
- Base backups from cron on the server (root): weekly full, daily differential, daily check. Lines are at the top of
  `deploy/backup.sh`. Four weekly fulls are kept (about a month of point-in-time recovery).
- Optional: `BACKUP_HEARTBEAT_URL` in the cron line pings a second monitor after each backup.
- Academy files: rely on the bucket provider's durability and turn on versioning. Video stays in Bunny.

**Restore drill (do it on staging before launch, then every quarter):**

```bash
docker compose stop web app worker scheduler postgres
docker compose run --rm --no-deps -u postgres --entrypoint bash postgres -c \
  'rm -rf /var/lib/postgresql/data/* && pgbackrest --stanza=m3een --type=time "--target=2026-12-20 10:00:00+00" restore'
docker compose up -d
```

Without `--type/--target` it restores to the latest archived WAL. Write down how long it took.

## Monitoring

| What                        | How                                                                                                                               |
| --------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Site up                     | An external uptime monitor (you choose the service) on `https://app.m3een.io/up`, `https://admin.m3een.io/login` and one academy. |
| Scheduler, database, server | Dead-man's switch: set `M3EEN_HEARTBEAT_URL` (Healthchecks.io, Better Stack or similar); alerts when pings stop.                  |
| Backups                     | `BACKUP_HEARTBEAT_URL` in the backup cron lines; `./backup.sh check` daily.                                                       |
| Containers                  | Docker health checks restart unhealthy containers; `docker compose ps` shows their state.                                         |
| Logs                        | All containers log to Docker (`docker compose logs -f app`), rotated at 5 × 20 MB per container.                                  |
| Security events             | The Super Admin security page (sign-in failures, MFA changes, lockouts) and Cloudflare's security events.                         |
| Resources                   | Hostinger's panel for CPU, memory and disk; alert on disk above 80%.                                                              |

Not set up yet: error tracking (Sentry or similar) and metrics dashboards. Both can be added without changing this
layout.

## Sizing

`production.env.example` and `staging.env.example` size PHP-FPM, PostgreSQL and the container limits for KVM 4 and
KVM 2. They assume KVM 4 = 4 vCPU / 16 GB RAM and KVM 2 = 2 vCPU / 8 GB RAM; **check your plan** and adjust
`PG_SHARED_BUFFERS` (about 25% of RAM) and `FPM_MAX_CHILDREN` (about 60–80 MB per child) if it differs. When the
database outgrows the shared server, move PostgreSQL to its own server first; the app only needs `DB_HOST` changed.

## First deployment checklist

1. Staging server set up (sections 1 to 4), `DEPLOY_HOST` set on the `staging` environment.
2. Merge to `main`; watch the `deploy` workflow. On the server: `docker compose ps` all healthy, `./backup.sh stanza`.
3. Sign up on `app.` with your e-mail, then make that account a Super Admin (this needs the migrator role):
   `docker compose run --rm --no-deps -e M3EEN_ALLOW_MIGRATOR=1 -e DB_MIGRATOR_PASSWORD="$(cat secrets/migrator_password)" app php artisan m3een:staff <email> super_admin`.
4. Walk through: sign-up, academy creation, branding, a custom domain (Cloudflare for SaaS), a course with a Bunny
   video, a test-mode payment with each gateway's sandbox, a refund, a subscription invoice, a live session.
5. Restore drill (above). Then an external scan of staging and the open items in the Security Test Report.
6. Production: the same setup with live keys, then deploy the SHA that passed on staging.
