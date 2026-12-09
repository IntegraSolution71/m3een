# Phase 3: academy provisioning and white-label academy

Implements P3 of the approved phase 1 architecture doc and section 6 of the project instructions:
academy sign-up, branding, the public academy site, `name.m3een.io` subdomains, custom domains with DNS
verification and automatic SSL, a branded student portal shell, and the academy's email identity.

## What a new academy gets

`TenantProvisioner` (P2) now also calls `AcademyDefaults`, so an academy works the moment it is created:

- its `name.m3een.io` subdomain (primary, verified);
- one `academy_settings` row with default colours (`#0F766E`, `#F59E0B`) and the IBM Plex Sans Arabic font;
- three published pages (home, about, contact) in the academy's language;
- the default roles and the owner's membership (P2).

Sign-up on `app.m3een.io` checks the address live (`GET /academies/slug-available`, rate limited, answered by
the SECURITY DEFINER function `m3een_slug_taken`, which returns only yes or no). After creating the academy the
owner is sent through the one-time hand-off link straight to `/manage/branding` on the academy's own host.
Owners still pass the MFA requirement from P2 first.

## Tables (all tenant tables: `tenant_id`, forced RLS, `tenant_isolation` policy)

| Table                      | Purpose                                      | Notes                                                                                                                      |
| -------------------------- | -------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `files`                    | Uploaded academy files                       | `CHECK (storage_key LIKE 'tenants/' \|\| tenant_id \|\| '/%')`: a row can never point at another academy's prefix          |
| `academy_settings`         | Brand, contact, social links, email identity | One per academy; colours `CHECK`ed as `#RRGGBB`; logo/favicon are composite FKs to `files` (`ON DELETE SET NULL (column)`) |
| `pages`                    | Home, about, contact, per language           | `blocks` is JSON of typed blocks; unique `(tenant_id, slug, locale)`                                                       |
| `tenant_domains` (changed) | Custom domains                               | New columns `verification_token`, `provider_ref`, `dns_verified_at`, `last_checked_at`, `last_error`                       |

## White-label branding

- Name, tagline, description, logo, favicon, main and button colours, heading and text fonts, contact details,
  social links, and the "Powered by M3een" footer line.
- Fonts are an allow-list of self-hosted Arabic fonts (IBM Plex Sans Arabic, Cairo, Tajawal, Noto Kufi Arabic).
  No request goes to a font CDN.
- Text colour on the brand colours is chosen by WCAG contrast (`Theme::readableTextOn`), so buttons stay readable.
- The brand is shared as the `brand` Inertia prop on the academy's host only. `BrandStyle` sets CSS variables,
  so every screen on the academy host is branded: the public site, the login and sign-up screens, and the dashboard.
- Logos: PNG, JPG or WebP up to 2 MB; favicons: PNG or ICO up to 512 KB. **SVG is refused** because it can carry
  script. Files are stored under `tenants/<tenant_id>/<purpose>/` and served from the academy's own host
  (`/brand-assets/{id}`) with `nosniff` and a `default-src 'none'` CSP. Another academy's file id is a 404.
- Pages are typed blocks (hero, text, features, call to action). Only the fields of each block type are kept,
  text is rendered as text (never HTML), and button links must be a local path or an `https://` URL.

## Custom domains

1. The owner adds a host. It is normalised (scheme, path, port removed; Arabic IDN converted to ASCII) and stored
   as a **pending claim** with a random token. Several academies may claim the same pending host, so nobody can
   block a domain they do not control (this replaces P2's global unique index on `host`).
2. The owner adds two DNS records: `TXT _m3een-verify.<host>` = token (ownership) and `CNAME <host>` →
   `customers.m3een.io` (routing). Apex domains may use A records to `M3EEN_CUSTOM_DOMAIN_IPS` or CNAME flattening.
3. "Check now", or the scheduler every five minutes (`m3een:domains-check`), looks both up. The list of pending
   domains comes from the SECURITY DEFINER function `m3een_domains_due_for_check()` (ids only); each check then runs
   as a `TenantJob` inside its own academy's scope.
4. When DNS is right the host is registered with the SSL provider. Only when the certificate is active does the
   domain get `verified_at`, and only then does `m3een_resolve_host` serve it.
5. A partial unique index (`host WHERE verified_at IS NOT NULL`) makes a live host unique across M3een.
   A second academy that tries to verify the same host gets "already connected to another academy".

The owner can make a connected domain the main address (`Tenant::url()` then uses it) and remove it again
(the M3een subdomain becomes the main address). The M3een subdomain itself cannot be removed.

### SSL automation

`SslProvider` has two implementations, chosen by `M3EEN_SSL_PROVIDER`:

- `cloudflare`: Cloudflare for SaaS custom hostnames. `POST /zones/{zone_id}/custom_hostnames` with
  `{"hostname": ..., "ssl": {"method": "http", "type": "dv"}}`, then `GET .../custom_hostnames/{id}` until both the
  hostname status and `ssl.status` are `active`. Cloudflare issues and renews the certificate. Blocked hostnames and
  timed-out validations are reported as failed. Source: https://developers.cloudflare.com/api/resources/custom_hostnames/
- empty (local, staging): `NullSslProvider` reports certificates as active; TLS is handled outside the app.

Production setup (not done, needs the Cloudflare account): enable Cloudflare for SaaS on the `m3een.io` zone, create
the fallback origin `customers.m3een.io` pointing at the VPS, and set `CLOUDFLARE_API_TOKEN` (Custom Hostnames edit
permission only) and `CLOUDFLARE_ZONE_ID`.

## Email identity

Academy mail extends `AcademyMailable`. It is sent **from M3een's own verified address** with the academy's name
as the sender name, and `Reply-To` set to the academy's reply-to (or contact) address. This keeps SPF, DKIM and DMARC
passing without anyone spoofing the academy's domain. The sender name refuses line breaks, `<`, `>` and quotes, so it
cannot inject headers. The settings page can send a branded test email. Sending from the academy's own domain needs
SPF/DKIM records per academy and a mail provider with domain verification; that is left for a later phase.

## Permissions

| Screen                 | Needs                                                     |
| ---------------------- | --------------------------------------------------------- |
| Branding, pages        | `settings.manage` (owner, academy admin)                  |
| Domains, email: view   | `domains.view` or `domains.manage` (owner, academy admin) |
| Domains, email: change | `domains.manage` (owner only)                             |

## Tests

35 new feature tests in `tests/Feature/Academy` (custom domains 13, branding 11, site, pages and email 11),
plus the P2 suites. Cross-academy checks include: another academy's logo id is a 404 on your host, another academy's
domain id is a 404 for check and delete, branding rows of other academies are invisible under RLS, a file row cannot
point at another academy's storage prefix, a pending claim cannot squat a domain, and a live host cannot be verified
twice.

## Deviations from the phase 1 doc

1. `academy_settings` stores colours and fonts as typed columns instead of `colors`/`fonts` JSON, so the database can
   check them.
2. `email_from` became `email_from_name` + `email_reply_to` (see Email identity above).
3. The global `UNIQUE (host)` on `tenant_domains` became `UNIQUE (tenant_id, host)` plus a partial unique index on
   verified hosts, to stop domain squatting. `HostResolutionTest` was updated to match.
4. `certificate_templates` (branded certificates) are deferred to P4 with courses.

## Not done in P3

- Hiding "Powered by M3een" is allowed for every plan for now; it becomes a plan entitlement (`white_label`) in P6.
- Super Admin view of all custom domains (P7).
- Images inside pages, and more page types beyond home/about/contact.
- Queued academy mail: `AcademyMailable` captures everything it needs when built, so it can be queued later.
