# White-label architecture

Deliverable 9. How each academy looks and is reached as its own brand. Built in phase 3; details and tests in
`docs/phase-3-academy.md`. Owner-facing steps are in the teacher manual (`docs/manuals/en/teacher-manual.md`).

## What an academy controls

| Item                                               | Where stored                                                                                     | Rules                                                                                                       |
| -------------------------------------------------- | ------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------- |
| Name, tagline, description                         | `academy_settings`                                                                               | One row per academy                                                                                         |
| Logo, favicon                                      | `files` (purposes `logo`, `favicon`), linked from `academy_settings`                             | PNG/JPG/WebP ≤ 2 MB; PNG/ICO ≤ 512 KB; SVG refused (can carry script)                                       |
| Main and button colours                            | `academy_settings` typed columns, `CHECK` `#RRGGBB`                                              | Text colour on them chosen by WCAG contrast (`Theme::readableTextOn`)                                       |
| Heading and text fonts                             | `academy_settings`                                                                               | Allow-list of self-hosted Arabic fonts: IBM Plex Sans Arabic, Cairo, Tajawal, Noto Kufi Arabic; no font CDN |
| Home, about, contact, terms, privacy pages         | `pages` (`slug`, `locale`, typed `blocks` JSON)                                                  | 13 section types, data sections filled from the academy's own records; see `docs/ui-redesign.md`            |
| Link colour, homepage cover, footer text, showcase | `academy_settings` (`secondary_color`, `hero_image_file_id`, `footer_about`, `show_in_showcase`) | Cover PNG/JPG/WebP ≥ 800×300, ≤ 2 MB                                                                        |
| Contact details, social links                      | `academy_settings`                                                                               | Shown in the footer and contact page                                                                        |
| "Powered by M3een" footer                          | `academy_settings`                                                                               | Can be hidden only with the plan feature `hide_powered_by`                                                  |
| Certificates                                       | `certificate_templates`                                                                          | Heading, body with `:student`, `:course`, `:academy`, `:date`, signer, colour                               |
| E-mail identity                                    | `academy_settings.email_from_name`, `email_reply_to`                                             | See below                                                                                                   |
| Google Analytics, Meta Pixel ids                   | `academy_settings`                                                                               | Loaded on public site pages only, with the plan feature `marketing_tools`                                   |

## Website templates

Besides colours, fonts and images, the academy chooses one of five ready-made
website designs (Classic, Bold, Minimal, School for institutions, Creator for
individual teachers). It applies to every public page and the sign-in screens
and keeps all content. Details in [ui-redesign.md](ui-redesign.md#ready-made-website-templates).

## How the brand reaches every screen

The academy host shares the brand as the `brand` Inertia prop. `BrandStyle` turns it into CSS variables, so the public
site, login and sign-up screens, the student portal and the management screens all use the academy's colours, fonts and
logo. Brand files are served from the academy's own host (`/brand-assets/{id}`) with `nosniff` and a strict CSP; another
academy's file id is a 404. Students never see M3een's identity except the optional footer line.

## Addresses

- **Subdomain**: every academy gets `<slug>.m3een.io` when created (3 to 63 characters, reserved words refused, checked
  live by `m3een_slug_taken`). It cannot be removed.
- **Custom domain**: the owner adds a host; it is stored as a **pending claim** with a random token, so nobody can block a
  domain they do not control. The owner adds `TXT _m3een-verify.<host>` (ownership) and `CNAME <host> →
  customers.m3een.io` (routing; apex domains may use A records to `M3EEN_CUSTOM_DOMAIN_IPS` or CNAME flattening).
  `m3een:domains-check` (every 5 minutes) or "Check now" verifies both, then registers the host with the SSL provider.
  Only when the certificate is active does the domain get `verified_at` and start resolving. A partial unique index makes
  a live host unique across M3een. The owner can make a verified domain the main address.
- **SSL**: `M3EEN_SSL_PROVIDER=cloudflare` uses Cloudflare for SaaS custom hostnames (Cloudflare issues and renews
  certificates). Empty uses `NullSslProvider`, which reports certificates active (local and staging).
- **Password reset links** are always built on `<slug>.m3een.io`, never on a custom domain, because the academy owner
  controls that domain's DNS (security finding SEC-01).

## E-mail identity

Academy mail (`AcademyMailable`) is sent from M3een's own verified address with the academy's name as the sender name and
`Reply-To` set to the academy's address. SPF, DKIM and DMARC therefore pass without spoofing the academy's domain. The
sender name refuses line breaks, angle brackets and quotes (no header injection). Sending from the academy's own domain
is not built.

## State on staging (December 2026)

Subdomains work. Custom domains can be verified, but Cloudflare for SaaS is not enabled on the m3een.io zone, so
visitors cannot reach them yet. Production needs: Cloudflare for SaaS enabled, fallback origin `customers.m3een.io`, and
`CLOUDFLARE_API_TOKEN` (Custom Hostnames edit only) and `CLOUDFLARE_ZONE_ID`.
