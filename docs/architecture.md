# SaaS technical architecture

Deliverable 3. How M3een is built today (code in `main`, December 2026). The approved design is the phase 1 document
(https://claude.ai/artifact/Byk5epcicUfhawkqwGf63S, approved 9 December 2026); this file records what was actually
built and where it differs. Detailed notes per phase are in `docs/phase-*.md`.

## Product boundary

M3een (Product B) is a separate application from bedayaonline.com (Product A): its own repository
(`IntegraSolution71/m3een`), database, login, storage, deployment, monitoring and backups. Nothing in M3een calls or
reads Product A. A future integration would be an optional API.

## Stack

| Layer     | Choice                                                                                                    |
| --------- | --------------------------------------------------------------------------------------------------------- |
| Backend   | Laravel 13, PHP 8.3, Fortify (login, 2FA), Sanctum (API tokens)                                           |
| Front end | Inertia 3 + React 19 + Tailwind 4, server-rendered pages, Arabic (RTL) and English                        |
| Database  | PostgreSQL 16 with row-level security; also used for sessions, cache and the queue (no Redis yet)         |
| Video     | Bunny Stream (direct TUS upload, token-signed embed playback); a fake provider for local and staging      |
| Files     | Local disk on staging; S3-compatible bucket in production (`tenants/<tenant_id>/…` keys)                  |
| Edge      | Cloudflare (DNS, TLS, WAF); Cloudflare for SaaS for academy custom domains (not enabled yet)              |
| Hosting   | Hostinger VPS, Docker Compose: `web` (nginx), `app` (PHP-FPM), `worker`, `scheduler`, `postgres`          |
| CI/CD     | GitHub Actions: tests on every PR and `main`; images to GHCR; staging deploy automatic, production manual |

Deviation from the design: AWS (ECS, RDS) was replaced by Hostinger VPS servers, and Redis was left out; the
database drivers carry sessions, cache and queues until load needs Redis.

## Hosts (zones)

| Host                               | Zone    | Serves                                                            |
| ---------------------------------- | ------- | ----------------------------------------------------------------- |
| `app.m3een.io`                     | central | Sign up, "My academies", creating academies; all outside webhooks |
| `admin.m3een.io`                   | admin   | Super Admin console (platform staff only, 2FA always required)    |
| `<slug>.m3een.io` or custom domain | tenant  | One academy: public site, learning, management, `/api/v1`         |

`HostZone` decides the zone from the host. `RequireZone` keeps each route in its zone. Unknown hosts get 404.

## Modules

A modular monolith: `app/Modules/<Module>` with its own models, controllers, services, console commands and tests.

| Module        | Responsibility                                                                              |
| ------------- | ------------------------------------------------------------------------------------------- |
| Tenancy       | Host resolution, tenant scope per request, provisioning, custom domains, academy hand-off   |
| Identity      | Users, memberships, roles and permissions, MFA rules, API tokens, platform staff            |
| Organization  | Branches, departments, staff invitations, custom roles, institution reports and finance     |
| Branding      | Academy settings, brand assets, pages, website templates, public site, e-mail identity      |
| Files         | `TenantFileStore`: storage keys under the tenant's prefix, size and type checks, quota      |
| Courses       | Categories, subjects, courses, sections, lessons, resources, bundles, video assets          |
| Learning      | Catalogue, enrollment, progression, lesson player, bundle site                              |
| People        | Student and teacher profiles, guardian links, children pages                                |
| Certificates  | Templates, issuing, verification page                                                       |
| Classes       | Class groups, sessions, attendance, schedule                                                |
| Assessments   | Question banks, exams, attempts, grading, results                                           |
| Live          | Zoom integration, live sessions, Zoom webhook, reminders                                    |
| Notifications | Announcements, in-app and e-mail notifications, preferences                                 |
| Messaging     | SMS (Twilio, CEQUENS, SMS Misr) and WhatsApp (Meta Cloud API) on the academy's own accounts |
| Payments      | Gateway adapters, orders, webhooks, refunds, reconciliation, academy ledger, reports        |
| Billing       | M3een plans, subscriptions, entitlements, invoices, Bedaya gateway, platform ledger         |
| Marketing     | Coupons, tracking links, pixel ids                                                          |
| Analytics     | Page views, academy analytics and export                                                    |
| Integrations  | Outgoing signed webhooks                                                                    |
| Support       | Tickets and support access grants (academy side)                                            |
| HelpDesk      | The academy's own contact form and help desk (people writing to the academy)                |
| Library       | Academy articles and downloadable resources                                                 |
| Insights      | Students at risk, weak topics (rules over the academy's own data, no AI)                    |
| Ai            | `AiGateway` (provider, opt-in, credits, daily cap, usage log) and the AI features           |
| Platform      | Super Admin console: directory, monitoring, oversight, ticket desk, support viewer          |
| Audit         | Append-only audit log, monthly partitions                                                   |

## Request flow (academy host)

1. **Resolve the host.** `ResolveTenant` calls the `SECURITY DEFINER` function `m3een_resolve_host` (owned by the
   `NOLOGIN` role `m3een_resolver`), which returns only the tenant id for a verified host.
2. **Scope the request.** The whole request runs in one transaction with `SET LOCAL app.tenant_id` and
   `app.user_id`. Row-level security then hides every other academy's rows.
3. **Academy state.** `EnsureAcademyIsUsable` lets trial, active and past-due academies through; read-only academies
   refuse writes with 423 except student work; suspended and cancelled academies show a notice, except billing and
   support pages for the owner.
4. **Authentication.** Host-only session cookies, bound to their zone. Sanctum tokens carry the tenant id and are
   refused on any other host.
5. **Membership and MFA.** `RequireMembership` needs an active membership in this academy; `RequireMfa` applies the
   two-factor rules (`M3EEN_REQUIRE_OWNER_MFA`, `M3EEN_REQUIRE_STAFF_MFA`).
6. **Permission.** Every permission is a Gate, checked with its scope (all, branch, own, assigned, self, children).
   See `docs/roles-and-permissions.md`.
7. **Plan limits.** `Entitlements` checks the plan, add-ons and overrides before actions that consume a limit.

Webhooks (payments, billing, Zoom, video, messaging) arrive on `app.m3een.io` without a tenant. The URL carries the
connection id; a resolver function maps it to its academy; the signature is checked with that academy's own secret
inside that academy's scope.

## Background work

Queue worker (`queue:work`, database driver) and scheduler (`schedule:work`). Tenant jobs use the `TenantJob` trait and
`ScopeToTenant` middleware to restore the tenant scope. Scheduled commands (`routes/console.php`):

| Command                                   | When             | Purpose                                                          |
| ----------------------------------------- | ---------------- | ---------------------------------------------------------------- |
| `m3een:domains-check`                     | every 5 minutes  | DNS and certificate checks for pending custom domains            |
| `m3een:live-reminders`                    | every 5 minutes  | One reminder per live session starting within the hour           |
| `m3een:payments-reconcile`                | every 10 minutes | Retry failed webhooks, query pending orders, expire orders       |
| `m3een:payments-reconcile --verify-paid`  | daily 03:30      | Re-check orders paid in the last two days                        |
| `m3een:billing-run`                       | hourly           | Subscription lifecycle, renewal invoices, Bedaya gateway queries |
| `m3een:messages-release`                  | every 5 minutes  | Release SMS held for quiet hours                                 |
| `m3een:webhooks-retry`                    | every minute     | Retry outgoing webhooks                                          |
| `m3een:membership-reminders`              | daily 09:00      | Remind students whose membership ends within three days          |
| `m3een:at-risk-digest`                    | Sunday 08:00     | Weekly students-at-risk summary                                  |
| `m3een:parent-summaries`                  | Thursday 18:00   | Weekly AI summary for parents (academies that turned it on)      |
| `auth:clear-resets`, `queue:prune-failed` | daily            | Housekeeping                                                     |
| heartbeat                                 | every 5 minutes  | Pings `M3EEN_HEARTBEAT_URL` when set                             |

Platform jobs never read across academies directly: they get ids from `SECURITY DEFINER` functions and then act inside
each academy's scope, one at a time.

## Data and isolation

Shared PostgreSQL database, `tenant_id` on every tenant row, forced row-level security, composite foreign keys. Full
design: `docs/tenant-isolation.md`. Tables: `docs/database-schema.md`.

## Money flows

Two flows that never share a table, gateway account or webhook address:

- **Students → academy**: the academy's own gateway account. `docs/payment-gateway-spec.md`.
- **Academy → Bedaya**: Bedaya's own gateway account and ledger. `docs/subscription-spec.md`.

## White label

Branding, pages, subdomains, custom domains and e-mail identity: `docs/white-label.md`.

## Differences from the phase 1 design

| Design                                                                             | Built                                                                                 |
| ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| AWS Frankfurt, managed RDS and Redis                                               | Hostinger VPS, PostgreSQL in Docker, no Redis                                         |
| `m3een_platform` database role for the console                                     | Staff use the app role; cross-academy reads only through `SECURITY DEFINER` functions |
| Read-write support access (24 h)                                                   | Read-only support access only, up to 168 h (default 72), no impersonation             |
| Translatable `jsonb` text columns                                                  | One language per row (pages per locale), UI strings in `lang/ar.json`                 |
| Global `UNIQUE(host)` for domains                                                  | Pending claims per academy plus a partial unique index on verified hosts              |
| Envelope encryption with a cloud key service                                       | Laravel encrypted casts keyed by `APP_KEY` (no key rotation procedure yet)            |
| `report_exports`, `notification_templates` (receipts and devices built in phase 1) | Not built yet                                                                         |
| Card-on-file renewal                                                               | Invoices paid by the owner or recorded by staff                                       |
| Academy e-mail from its own domain                                                 | Sent from M3een's address with the academy's name and reply-to                        |

## AI (Phase 3)

AI features call Anthropic Claude through one service, `App\Modules\Ai\Services\AiGateway`, with M3een's own API key
(`M3EEN_AI_PROVIDER`, `M3EEN_ANTHROPIC_API_KEY`; `none` by default and on staging). Every call checks, in order: provider
configured, `ai_features` in the plan, the academy's own switch, monthly credits, and the student daily cap. Prompts never
carry names or contact details (`PromptScrubber`); `ai_requests` logs tokens and credits, never text. Details:
[ai-foundation.md](ai-foundation.md).
