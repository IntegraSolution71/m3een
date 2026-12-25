# Security Test Report (phase 9)

Cross-academy security review of M3een before commercial launch. Covers phases 2 to 7 as merged into `main` on
2026-12-14 (merge `2dfbb0e`), and phase 8 (analytics, marketing, SMS/WhatsApp, outgoing webhooks; merge `73980c1`)
in a second pass the same day (see "Phase 8 review").

> **Scope note (25 December 2026).** Pull requests 19 to 50 (new design and website templates, the post-launch Phase 1
> and Phase 2 features, and Phase 3 insights and AI), merged between 14 and 21 December 2026, have **not** had a separate
> review like the one below. Each added its own tests, and new academy addresses were added to the cross-academy sweep
> (`CrossTenantWebSweepTest`); CI passed 663 tests on `main` at `41fdfb9`. A review of these changes (file uploads for
> transfer receipts and the library, the public placement and help desk links, Google sign-in, lesson embeds, and the AI
> prompts) is still to do before launch.

Method: code review of every tenant boundary listed below, an automated sweep of every academy address with another
academy's records, targeted tests for each finding, and the full suite. No server, domain or third-party account was
touched; nothing was deployed.

## Result

| Area                       | Result                                                                                               |
| -------------------------- | ---------------------------------------------------------------------------------------------------- |
| Academy web addresses      | No cross-academy access. Every address called with another academy's records: all 403 or 404.        |
| API (`/api/v1`)            | No cross-academy access (existing `CrossTenantApiTest`). Error message leak fixed (SEC-02).          |
| Row-level security         | Forced on every academy table; app role cannot bypass it (existing catalog tests).                   |
| File storage               | Isolated by key prefix and lookups in scope. Two hardening fixes (SEC-05, SEC-06).                   |
| Background jobs, scheduler | Every job and scheduled command runs inside one academy's scope. No issue.                           |
| Exports and reports        | Scoped by academy (RLS) and by branch; money exports need academy-wide roles. No issue.              |
| Webhooks                   | Signature checked with the academy's own secret before anything is stored. No issue.                 |
| Outgoing webhooks (P8)     | **Fixed: addresses could reach internal services (SEC-07); URL change needed no password (SEC-08).** |
| Support access             | Needs the academy's in-force grant on every request; read-only; audited. No issue.                   |
| Institution roles          | No-escalation rules hold (phase 7 tests). No issue.                                                  |
| Accounts across academies  | **Fixed: password reset links could be sent to an academy-controlled domain (SEC-01).**              |
| Deployment                 | S3 driver was missing (DEP-01); browser headers and proxy handling added (SEC-03, SEC-04).           |

Tests: **481 pass** after phase 8 was merged in (444 on `main` + phase 9 tests), Pint, PHPStan and the front-end checks clean.

## Findings

Severity is my judgement of impact and likelihood for M3een's setup. All findings are fixed in this branch except
where "Open" is stated.

### SEC-01 Password reset links built on custom domains (High, fixed)

M3een has one login for every academy, so a password reset link opens the person's whole account in every academy.
Laravel builds the link on the host the reset was asked from. Any academy owner can verify a custom domain and later
point its DNS at their own server (verified domains are not re-checked). They could then ask for a reset for any
M3een user's e-mail on that domain: M3een sends a genuine e-mail with a link to the owner's domain, and if the person
clicks it, the owner receives the token and can take over the account, including staff or owner roles in other
academies.

Fix: `FortifyServiceProvider::configureAccountLinks()` builds reset links on M3een's own hosts only. A request on a
custom domain gets a link on the academy's `<slug>.m3een.io` address (still the academy's brand, M3een's DNS);
`app.`, `admin.` and `<slug>.` requests keep their host.
Test: `tests/Feature/Security/AccountLinkHostTest.php` (fails without the fix; the moved link still resets the
password).

### SEC-02 API 404s named the model class and echoed the id (Low, fixed)

In production, Laravel's JSON 404 for a missing record reads "No query results for model [App\Modules\...\Course]
<id>". It leaks internal structure, not another academy's data. Fix: `bootstrap/app.php` maps
`ModelNotFoundException` to a plain "Not found." Test: `HardeningTest::test_api_404s_do_not_name_the_model_or_echo_the_id`.

### SEC-03 No browser security headers (Medium, fixed)

No page set `X-Frame-Options`/`frame-ancestors`, so the admin console, gateway settings and payment pages could be
framed by another site (clickjacking). New `App\Http\Middleware\SecurityHeaders` on every web response:
`X-Frame-Options: SAMEORIGIN`, CSP `frame-ancestors 'self'; base-uri 'self'; object-src 'none'`, `nosniff`,
`Referrer-Policy: strict-origin-when-cross-origin`, a `Permissions-Policy` that turns off camera, microphone, location
and payment APIs, `Cross-Origin-Opener-Policy`, and HSTS on HTTPS outside local/testing (`includeSubDomains` only on
m3een.io, never on an academy's custom domain). Responses that set their own header (file downloads) keep it.
Tests: `HardeningTest`. **Open:** a full script Content-Security-Policy needs nonces in the Inertia/Vite front end.

### SEC-04 Visitor address behind Cloudflare and nginx (Medium, fixed by design)

Behind a proxy, every visitor would share the proxy's address: per-address limits (sign-in, password reset) would
lock everyone out together, and the audit log and security page would show the wrong address. The deployment now has
nginx take the visitor address from `CF-Connecting-IP` **only for Cloudflare's published ranges**
(`deploy/cloudflare-ips.sh`) and pass it to PHP-FPM directly, while dropping any `X-Forwarded-*` headers. The app
trusts no proxy headers by default; `config/trustedproxy.php` (`TRUSTED_PROXIES`) exists for a future load balancer.
Test: `HardeningTest::test_forwarded_addresses_are_believed_only_from_the_trusted_proxy`.

### SEC-05 Generic `/storage/{path}` route (Low, fixed)

The local disk had `serve => true`, which registers a signed-URL file route with no academy check. Nothing used it.
Turned off; academy files are only streamed by controllers that check the academy and the person.
Test: `HardeningTest::test_there_is_no_generic_storage_route`.

### SEC-06 File key could climb out of the academy's folder (Low, fixed)

The database check required keys to start with `tenants/<tenant_id>/`, but `tenants/<a>/../<b>/x` passes it.
Keys are built by the app from fixed parts, so this was not reachable from input. New migration
`2026_12_14_001900_harden_file_storage_keys` also refuses `..`, `\` and `//`. Test: `HardeningTest`.

### DEP-01 No S3 driver installed (deployment blocker, fixed)

Production stores academy files on S3-compatible storage, but `league/flysystem-aws-s3-v3` was not installed, so the
`s3` disk could not be built. Added to `composer.json`. Test: `ProductionReadinessTest`.

### SEC-07 Webhook addresses could reach internal services (Medium, fixed)

Phase 8 lets an academy send signed events to an `https://` address of its choice. `SafeUrl` used PHP's private and
reserved range flags, which let through IPv4 hidden in IPv6 (`::ffff:127.0.0.1`, `::ffff:169.254.169.254`, NAT64
`64:ff9b::/96`, 6to4 `2002::/16`), carrier-grade NAT `100.64.0.0/10`, `192.0.0.0/24`, `198.18.0.0/15`, multicast and
`240.0.0.0/4`. Also the address was checked, then curl resolved the name again, so a DNS answer that changed in between
(DNS rebinding) could still point the request inside. Now `SafeUrl::isPublic()` unwraps embedded IPv4 and refuses those
ranges, and `DeliverWebhook` pins the connection to the checked address (`CURLOPT_RESOLVE`). Test: `SafeUrlTest`.

### SEC-08 Changing a webhook address needed no password (Low, fixed)

Adding an endpoint asked for the password again, but changing an existing endpoint's address did not, so a stolen
session could redirect signed order and enrollment events. `PUT /manage/webhooks/{endpoint}` now needs a recently
confirmed password. Test: `WebhookTest::test_changing_the_address_needs_a_recently_confirmed_password`.

### Lower-risk observations (open, no change made)

| Id     | Observation                                                                                                                                                                                                                                                        | Suggested next step                                                                     |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------- |
| OBS-01 | E-mail verification links are still built on the requesting host, custom domains included. A leaked link only verifies an address for an account the holder is signed in to; not exploitable on its own. Moving it would force a second sign-in on custom domains. | Decide with SEC-01's approach if verification is ever used to gate something more.      |
| OBS-02 | Verified custom domains are never re-checked, so a domain that stops pointing at M3een stays "live".                                                                                                                                                               | Re-check live domains daily; mark them broken after repeated failures.                  |
| OBS-03 | Any staff member with `platform.academy_data.access` can use an academy's grant, not only the requester.                                                                                                                                                           | Acceptable ("M3een support" is the grantee); revisit if the support team grows.         |
| OBS-04 | The plain invitation link sits in the queued mail payload (`jobs` table) until sent.                                                                                                                                                                               | Accepted: the table is not readable by academies; links expire in 7 days and work once. |
| OBS-05 | Gateways other than Paymob's HMAC and Stripe signature were tested only with fakes (Fawry, PayPal, Bedaya billing).                                                                                                                                                | Sandbox runs before taking real money (already listed in phase 5 and 6 notes).          |
| OBS-07 | Twilio status callbacks carry no timestamp, so a captured callback can be replayed. Statuses only move forward, so a replay changes nothing.                                                                                                                       | Accepted.                                                                               |
| OBS-08 | Visit counts can be inflated by anyone sending requests with a browser-like user agent.                                                                                                                                                                            | Accepted: counts are indicative and hold no personal data.                              |
| OBS-06 | No error tracking service (Sentry or similar) is installed.                                                                                                                                                                                                        | Add once an account exists; logs go to Docker meanwhile.                                |

## What was checked, area by area

**Academy addresses.** New `tests/Feature/Isolation/CrossTenantWebSweepTest.php` seeds two academies with a row in
nearly every academy table (courses, lessons, people, an exam attempt with a file answer, bundles, certificates,
classes, live sessions, notifications, a paid order with a refund request and a reconciliation issue, a ticket, a
support access request, a department, an invitation, a custom role). Academy A's owner, with every permission and a
fresh password confirmation, then calls every academy-host route that takes a parameter, with B's real ids, every
candidate id per parameter, and A's own parent with B's child for nested routes. Only 403 or 404 is accepted, the
answer must not contain the B id sent, and a checksum of all of B's rows must not change. 357 requests, 342 carrying
a real B record (only `invoice` and `resource` fell back to unknown ids). A route parameter the test does not know
fails it. A control run with A's own ids produced 200s and redirects, so the test does detect access.

**API.** Unchanged and passing: every `/api/v1` route with B's ids returns 404 with A's token; lists never contain B's
rows or ids.

**Database.** `RowLevelSecurityCatalogTest`, `NoTenantScopeTest`, `CompositeForeignKeyTest` and the per-phase isolation
tests: forced RLS with the `tenant_isolation` policy on every academy table (including the audit log partitions); the app
runs as `m3een_app` (no BYPASSRLS, owns nothing); cross-academy references are refused by composite foreign keys.
Cross-academy reads happen only through `SECURITY DEFINER` functions that return ids and totals.

**Files and video.** Keys are built from the academy in scope; every download controller looks the file up in the
academy's scope and checks the person; responses carry `nosniff` and a `default-src 'none'` CSP. Bunny playback links
are signed per view after M3een's own access check; upload signatures are per video and expire.

**Jobs and scheduler.** `SendLiveReminder`, `EmailNotification` and `CheckCustomDomain` use `TenantJob`: the academy
is captured at dispatch (dispatching without one fails) and restored by `ScopeToTenant`. The queued invitation mail
carries rendered values only. Scheduled commands (`m3een:domains-check`, `live-reminders`, `payments-reconcile`,
`billing-run`) list academies through definer functions and work inside each academy's scope. Queue connections
dispatch after commit.

**Exports and reports.** Ledger and finance CSVs need `exports.financial` (or `orders.manage`) academy-wide plus the
plan feature, are audited, and neutralise spreadsheet formulas. Branch managers see only their branches.

**Webhooks.** Payments, Zoom, video and Bedaya billing: the academy is found from an id by a definer function, the
signature is checked with that academy's own secret (empty secrets refused, Stripe and Zoom with a 5-minute window),
events are stored once per provider event id, and an unknown id and a bad signature get the same answer.

**Support access and the admin console.** Covered by `SupportAccessTest` and `PlatformAdminIsolationTest`: no grant,
no access (super admin included); expiry and revocation stop the next request; views are audited in the academy's own
log; admin pages answer 404 for another academy's ids.

**Sessions, tokens, sign-in.** Host-only cookies bound to their zone, Sanctum tokens bound to their academy, one-time
signed hand-off links checked against the academy and membership, MFA for owners and staff (existing
`TokensAndSessionsTest`, `HostResolutionTest`).

## Phase 8 review

- **Cross-academy access.** The sweep now covers every phase 8 academy address (coupons, tracking links, webhook
  endpoints and deliveries, messaging, analytics) with another academy's records: all answer 403 or 404, and
  `go/{slug}` with another academy's slug only sends the visitor to this academy's home page.
- **Outgoing webhooks.** SSRF hardened (SEC-07); redirects not followed; secret encrypted and shown once; adding,
  changing (SEC-08) and rotating need the password again; deliveries run in the academy's scope.
- **Messaging callbacks.** Twilio (`X-Twilio-Signature`, HMAC-SHA1 over the configured URL) and Meta
  (`X-Hub-Signature-256` over the raw body) are checked with the account's own secret inside the academy's scope, after
  a SECURITY DEFINER lookup that returns only the academy id; unknown account and bad signature answer the same.
- **Marketing.** Tracking links redirect only to the academy's own home, course or bundle (no open redirect); the
  attribution cookie is encrypted and read in scope. Coupon uses are counted with the coupon row locked. Analytics and
  pixel ids are validated (`G-…`, digits only) before they reach the page.
- **Exports.** The analytics CSV holds only numbers and dates; it needs `exports.run` and the plan feature, is audited,
  and money columns need report rights.

## How to keep this true

- Run `php artisan test tests/Feature/Isolation tests/Feature/Security` on every change (CI runs the isolation suite).
- A new academy route with a new parameter name fails `CrossTenantWebSweepTest` until it is mapped to its table; add
  a seeded row for new tables so the sweep sends real records.
- Before launch, run an external scan of the staging deployment and the sandbox runs in `docs/sandbox-runs.md`.
