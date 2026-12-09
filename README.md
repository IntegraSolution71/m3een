# مَعين — M3een

Multi-tenant platform where teachers and institutions run their own branded online academies (m3een.io).
Separate from the Bedaya marketplace: own code, database, auth and deployment.

Stack: Laravel 13, PostgreSQL 16 (row-level security), Inertia + React 19, Tailwind v4. Arabic (RTL) is the default locale, with English.

## Hosts

| Host                                          | Zone    | What it serves                             |
| --------------------------------------------- | ------- | ------------------------------------------ |
| `app.m3een.io` (and the root domain)          | central | sign up, "My academies", create an academy |
| `admin.m3een.io`                              | admin   | Bedaya staff (MFA required)                |
| `<slug>.m3een.io` or a verified custom domain | tenant  | one academy                                |

Sessions are host-only. Opening an academy from the central host uses a one-time signed hand-off link (60 s).

## Local setup

```bash
docker compose up -d postgres         # or run docker/postgres/init-roles.sh against your own Postgres 16
cp .env.example .env && php artisan key:generate
composer install && npm ci && npm run build
php artisan migrate --database=migrator --seed
```

Add `app.m3een.test`, `admin.m3een.test`, `ahmed.m3een.test` and `nile.m3een.test` to `/etc/hosts` for the demo academies. Demo logins (local only): `teacher@example.com` owns `ahmed`, `director@example.com` owns `nile`, both with password `password`. Owners must set up MFA on first visit to their academy.

## Deployment commands (every release)

```bash
php artisan migrate --force --database=migrator
php artisan db:seed --force --class=PermissionCatalogSeeder --database=migrator
php artisan m3een:audit-partitions          # monthly audit log partitions, 12 months ahead
php artisan m3een:staff someone@bedaya.example super_admin   # grant a platform staff role
```

The app connects as `m3een_app`, which cannot bypass RLS and owns nothing. Only deployments use `m3een_migrator`.

## Tests

```bash
php artisan test                                              # everything
php artisan test tests/Feature/Isolation tests/Feature/Audit  # cross-tenant isolation suite
```

See [docs/phase-2-foundation.md](docs/phase-2-foundation.md) for the design and its deviations from the phase 1 architecture doc.
Phase 4 (courses, lessons, enrollment, progress, video): [docs/phase-4-courses.md](docs/phase-4-courses.md).
Phase 4, part 2 (student, parent and teacher profiles, bundles, certificates, classes, attendance):
[docs/phase-4-people-classes.md](docs/phase-4-people-classes.md).
Phase 4, part 3 (question banks, exams, assignments, grading, results): [docs/phase-4-exams.md](docs/phase-4-exams.md).
Phase 4, part 4 (Zoom live sessions, announcements, notifications): [docs/phase-4-live-notifications.md](docs/phase-4-live-notifications.md).
