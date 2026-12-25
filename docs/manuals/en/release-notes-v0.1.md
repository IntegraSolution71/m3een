# M3een release notes: v0.1 (staging)

Date: 14 December 2026. Arabic version: [../ar/release-notes-v0.1.md](../ar/release-notes-v0.1.md). Next version:
[v0.2](release-notes-v0.2.md).

v0.1 is the first version of M3een running on a real server, at **app.m3een.io** (sign up and "My academies"),
**admin.m3een.io** (M3een staff) and **name.m3een.io** (each academy). It is a **staging** release for testing with
test data only. It is not open to the public, and its data will be wiped before launch.

The product is separate from bedayaonline.com: separate code, database and server setup.

## What is in v0.1

**Academies and identity**

- Sign up on app.m3een.io, one account for every academy, e-mail verification.
- Two academy types: individual teacher and institution.
- Two-factor sign-in (authenticator app). Required for M3een staff; optional for academy owners on staging.
- Every academy's data is isolated from every other academy at the database level (row-level security), and this is
  covered by automated tests.
- Roles: owner, academy admin, branch manager, teacher, teaching assistant, accountant, support staff, student, parent;
  custom roles for institutions.

**White-label academy**

- Branding: logo, browser icon, colours, Arabic fonts, contact details, social links.
- Home, about and contact pages built from blocks, in Arabic and English.
- `name.m3een.io` address; custom domains with DNS verification.
- Academy e-mails carry the academy's name and reply-to address.

**Learning**

- Courses, sections, video, text, file and quiz lessons, resources, free previews, drip and step-by-step order,
  prerequisites, access periods, bundles.
- Students, student profiles, parents linked to children, teacher profiles and a public teachers page.
- Certificates with templates and a public verification page (printed or saved as PDF from the browser).
- Classes, weekly sessions and attendance; personal schedule.
- Question banks; quizzes, exams and assignments; automatic and manual marking; results release.
- Live sessions with the academy's own Zoom account, or any meeting link; reminders; attendance from Zoom.
- Announcements; in-app and e-mail notifications with personal preferences.

**Money**

- Students pay the academy's own Paymob, Fawry, Stripe or PayPal account. No M3een commission.
- Orders, signed gateway webhooks, automatic enrolment after confirmed payment, refunds, reconciliation, the academy's
  ledger, payment reports and CSV export.
- M3een subscriptions: free trial, Basic, Professional, Business, Enterprise; limits per plan; upgrades, downgrades,
  add-ons, cancellation; grace, read-only and suspended states that never delete data; Bedaya's separate ledger.

**Super Admin console**

- Academy directory, creating academies for customers, suspension, domains, usage, payment monitoring, support ticket
  desk, safe read-only support access approved by the owner, platform audit log, security monitoring, platform
  settings, plan catalogue, academy subscriptions, invoices and M3een revenue.

**Institutions and growth**

- Branches and departments, staff invitations, reports per branch, finance page.
- Analytics, coupons, tracking links, the academy's own Google Analytics and Meta Pixel.
- SMS (the academy's own Twilio) and WhatsApp (the academy's own WhatsApp Cloud API number), opt-in only.
- Signed outgoing webhooks to the academy's own systems.

**Arabic first**: every screen is in Arabic (right to left) and English.

## Limits of this staging release

These are known and expected on staging. Do not rely on them until they are marked done.

| Area                   | State on staging                                                                                     |
| ---------------------- | ---------------------------------------------------------------------------------------------------- |
| Video                  | Test video service. Uploads finish, but no real video plays.                                         |
| Files                  | Stored on the server itself, not in cloud storage.                                                   |
| Database backups       | **No off-site backup.** Use test data only.                                                          |
| Custom domains         | Can be verified, but visitors cannot open them yet (the customer-domain certificate service is off). |
| Student payments       | Paymob, Fawry, Stripe and PayPal have not been tested against a real sandbox account.                |
| Paying M3een online    | Not configured. Staff record bank or cash payments by hand.                                          |
| Zoom, Twilio, WhatsApp | Tested only with simulated answers.                                                                  |
| Prices and plan limits | Drafts, not approved.                                                                                |
| Bandwidth usage        | Not metered; always shows 0.                                                                         |

## Not built yet

Sending academy e-mail from the academy's own domain; images inside pages; parents requesting a link or paying for a
child; bank-transfer payments from students; partial marks for multiple choice; device limits; automatic card renewal of
M3een plans; invoice PDFs and VAT lines; ticket attachments and e-mail tickets; security alerts; inbound SMS and
WhatsApp.

## Changes since the first staging deployment (14 December 2026)

- Owners can use the site without two-factor sign-in on staging (setting `M3EEN_REQUIRE_OWNER_MFA`). Staff still need
  it.
- When someone is sent to the Security page because their role needs two-factor sign-in, the page now says why and
  shows the two-factor section first.
- The "Enable 2FA" and "Disable 2FA" buttons are translated into Arabic.
- Deployments now refresh the permission catalogue every time.

## Quality

The automated suite (481 tests when the security review was merged, including the cross-academy isolation tests) runs
on every change to `main`, with code style, static analysis and type checks. The security review is in
`docs/security-test-report.md`.

## Before public launch

Sandbox runs with real test accounts (`docs/sandbox-runs.md`), cloud storage and off-site backups, the real video
library, the customer-domain certificate service, approved prices, a restore drill, an external security scan, and
moving testing off m3een.io before the public opens it.

## Update: new design and academy website (staging, December 2026)

- New look across M3een: navy, blue and teal, softer cards, clearer buttons and forms.
- Every academy gets a complete website: header with menu, cover section, categories, featured courses, teachers,
  benefits, learning journey, live figures, promotions, testimonials, FAQ and footer. Owners arrange the sections and
  see a live preview on desktop and mobile.
- New pages: teacher profiles, terms, privacy; a catalogue with filters and sorting; a richer course page (what you
  will learn, requirements, who it is for, earlier price, related courses).
- Branding: link colour, homepage cover image, footer text, and the option to appear on m3een.io.
- Dashboard: your courses in progress, upcoming live sessions and notifications; owners get academy figures and a setup
  checklist.
- The M3een website on app.m3een.io: features, plans (prices shown once published by M3een), academies showcase, FAQ.
- Search engines: each academy has its own sitemap and robots file; pages are rendered on the server.
