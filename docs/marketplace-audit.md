# Existing marketplace technical audit (bedayaonline.com)

Deliverable 2. Snapshot of the audit written on 9 December 2026, copied from the approved working document
(https://claude.ai/artifact/6CZnd6EApzvK4y86HFrb2Y). It uses public evidence only: bedayaonline.com was never logged into,
probed or changed, and no code or database copy was provided. Sections below are unchanged except this note.

**What changed since:** the stack was chosen (Laravel 13, PostgreSQL 16, Inertia + React), hosting moved from the AWS
suggestion to Hostinger VPS servers behind Cloudflare, and the roadmap at the end was replaced by the build order in
`docs/roadmap.md`. The gap table is answered feature by feature in `docs/product-requirements.md`.

This is a first-pass audit built only from public evidence: the live site and its public WordPress REST API index. No source code, database or admin access was available, so every item not visible from outside is classified "Requires further investigation". The recommended architecture and roadmap at the end are for approval; no development has started.

Naming: the new SaaS product is مَعين — M3een (domain m3een.io, academies at name.m3een.io), previously called **LearningHub** (Product B), built from scratch. Bedaya Online (bedayaonline.com, Product A) is the existing marketplace audited here and stays untouched.

## Scope and evidence

About a third of the 15 requested items can be answered from outside; the rest, especially database structure, real permissions and financial logic, need code and database access.

| Inspected                                                                                                        | Not inspected (needed)                                                   |
| ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| Public pages: home, courses, start, student, parent and instructor sign-up, level test, mid-year packages, terms | Source code of themes and plugins, including the custom `bsg` plugin     |
| Public REST API index at `/wp-json/` (lists installed plugin namespaces and routes)                              | Database schema and data volumes                                         |
|                                                                                                                  | WordPress admin settings (Tutor LMS, WooCommerce, payment, email, roles) |
|                                                                                                                  | Hosting, server, backups, logs, cron jobs                                |

I did not probe protected or data-returning API endpoints; an automated check of one endpoint was blocked as unauthorized access, which is correct without your written go-ahead and credentials.

Labels used: **\[Source\]** seen on a page or API index opened on 9 December 2026; **\[Inference\]** my reasoning from that evidence; **\[Memory\]** general knowledge of these plugins, unverified for Bedaya's versions. Feature status uses exactly four classes: Existing and working, Existing but needs modification, Missing and needs development, Requires further investigation. "Existing and working" is only used where the public site shows the feature operating.

## Technology stack and architecture

Bedaya is a single WordPress site (monolith) running Tutor LMS for learning, WooCommerce for selling, Elementor for pages, and one custom plugin (`bsg`) for exams, registration and teacher applications. Site timezone is Africa/Cairo and it sits behind Cloudflare \[Source\].

| Component                                                         | Evidence                                                                                                                                                | Role in Bedaya                                            | Label                                    |
| ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------- | ---------------------------------------- |
| WordPress                                                         | `wp/v2`, `wp-content` paths; application passwords enabled                                                                                              | Core CMS, users, roles                                    | \[Source\]                               |
| Tutor LMS                                                         | `tutor/v1` routes: courses, topics, lessons, quizzes, announcements, ratings                                                                            | Courses, lessons, quizzes, instructors, enrollment        | \[Source\]                               |
| Tutor LMS Pro (probable)                                          | Catalog filter offers "Bundle" course type                                                                                                              | Bundles, possibly certificates, Zoom, assignments         | \[Inference\]                            |
| WooCommerce                                                       | `wc/v1` to `wc/v3`, `wc/store`, `wc-admin`, `wc-analytics`, `add-to-cart` links                                                                         | Cart, checkout, orders, coupons, sales analytics          | \[Source\]                               |
| WooCommerce POS catalog                                           | `wc/pos/v1/catalog`                                                                                                                                     | Possibly in-person sales                                  | Requires investigation                   |
| Flexible Checkout Fields                                          | `flexible-checkout-fields/v1`                                                                                                                           | Custom checkout fields (likely receipt upload or phone)   | \[Source\] / \[Inference\]               |
| Custom plugin `bsg`                                               | `bsg/v1`: quizzes, attempts (regrade, publish, allow-retake), public quiz by code, results by token, students export, register, become-teacher, extract | Exams and level test, custom sign-up, teacher application | \[Source\] routes; purpose \[Inference\] |
| `wpms` plugin                                                     | `wpms/v1`: webhook, attachment-meta                                                                                                                     | Unclear: mail SMTP or media plugin                        | Requires investigation                   |
| Elementor, Elementor Pro, ElementsKit                             | Namespaces and meta generator 4.3.5                                                                                                                     | Page building, menus, Mailchimp widget                    | \[Source\]                               |
| Elementor AI and MCP composer, WordPress `mcp` and `wp-abilities` | Namespaces                                                                                                                                              | AI and agent access to the site                           | \[Source\]; risk noted in Security       |
| Yoast SEO, Jetpack                                                | Namespaces                                                                                                                                              | SEO, site services                                        | \[Source\]                               |
| Google Tag Manager                                                | GTM container on every page                                                                                                                             | Analytics and tracking                                    | \[Source\]                               |
| Cloudflare                                                        | Email obfuscation path                                                                                                                                  | CDN, DNS, protection                                      | \[Source\]                               |

Unknown: PHP and WordPress versions, hosting provider, server size, object cache, video host, email provider, cron setup, staging environment.

## Module inventory

Twelve modules are visible from outside; only the public catalog, sign-up and package pages can be called working without logging in.

| Module                             | What exists                                                                                      | Evidence                                                | Status                                                  |
| ---------------------------------- | ------------------------------------------------------------------------------------------------ | ------------------------------------------------------- | ------------------------------------------------------- |
| Public website and catalog         | Home, about, catalog with category, level, price and type filters, blog "library"                | Pages \[Source\]                                        | Existing and working                                    |
| Registration                       | Separate student, parent and instructor forms (name, username, email, password, WhatsApp mobile) | Pages \[Source\]                                        | Existing and working                                    |
| Level placement test               | Free test per grade and subject                                                                  | Page \[Source\]; likely `bsg` public quiz \[Inference\] | Requires further investigation                          |
| Courses and lessons                | Courses, topics, lessons, bundles, levels, ratings, announcements                                | `tutor/v1` \[Source\]                                   | Existing (behind login: Requires further investigation) |
| Live lectures                      | Packages sell one-hour live and recorded lectures                                                | Mid-year page \[Source\]; tool unknown                  | Requires further investigation                          |
| Quizzes and exams                  | Tutor quizzes plus custom `bsg` exams with grading, retakes, publishing, export                  | Routes \[Source\]                                       | Requires further investigation                          |
| Packages and student subscriptions | Per-lecture bundles and monthly packages per stage                                               | Pages \[Source\]                                        | Existing and working (as products)                      |
| Cart, checkout, coupons            | WooCommerce cart, school coupons                                                                 | Pages, routes \[Source\]                                | Existing and working                                    |
| Manual payment review              | InstaPay and Vodafone Cash with receipt, activation within 30 minutes                            | Terms \[Source\]                                        | Requires further investigation (back office unseen)     |
| Instructor management              | Sign-up, admin approval, `become-teacher` route                                                  | Terms, routes \[Source\]                                | Requires further investigation                          |
| Parent follow-up                   | Parent account, add children, reports, attendance, results                                       | Pages \[Source\]                                        | Requires further investigation                          |
| Teacher earnings and payouts       | Not visible publicly; Tutor LMS has an earnings and withdrawal module \[Memory\]                 | None                                                    | Requires further investigation                          |

## Database structure

The schema could not be inspected. Below is what these plugins normally create \[Memory, unverified for Bedaya's versions\]; the real schema, custom `bsg` tables and row counts need a database export.

| Area                              | Expected storage                                                                | Key relationships                                                              |
| --------------------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| Users                             | `wp_users`, `wp_usermeta` (roles, phone, parent links likely in meta)           | One row per student, parent, teacher, admin                                    |
| Courses, topics, lessons, quizzes | `wp_posts` with Tutor post types, `wp_postmeta`                                 | Course has topics; topic has lessons and quizzes; course author is the teacher |
| Enrollments                       | Tutor enrollment records in `wp_posts`                                          | Student to course, linked to the WooCommerce order that paid for it            |
| Quiz attempts                     | `wp_tutor_quiz_*` tables                                                        | Attempt per student per quiz, answers per question                             |
| Teacher earnings and withdrawals  | `wp_tutor_earnings`, `wp_tutor_withdraws`                                       | Earning per order item per instructor, with commission split                   |
| Orders and payments               | WooCommerce orders (HPOS `wp_wc_orders*` or legacy posts), order items, coupons | Order to customer, order items to course products                              |
| Custom exams (`bsg`)              | Unknown custom tables                                                           | Quizzes, attempts, public quiz codes, result tokens                            |
| Parent to child                   | Unknown                                                                         | Parent user to one or more student users                                       |

Multi-tenancy impact \[Inference\]: none of these tables carry a tenant identifier, so every one would need a tenant column or a separate site per tenant.

## User roles and permissions

Four account types are visible: student, parent, instructor and administrator. Real capabilities need the WordPress admin role settings.

| Role          | Visible evidence                     | Probable WordPress role               | Status                         |
| ------------- | ------------------------------------ | ------------------------------------- | ------------------------------ |
| Administrator | Approves teachers, reviews receipts  | `administrator`, maybe shop manager   | Requires further investigation |
| Instructor    | Sign-up form, admin approval         | Tutor instructor role \[Memory\]      | Requires further investigation |
| Student       | Sign-up form, enrolls, takes quizzes | `subscriber` or `customer` \[Memory\] | Requires further investigation |
| Parent        | Sign-up form, follows children       | Custom role or meta flag              | Requires further investigation |

Not present as far as visible: teaching assistant, accountant, support staff, finance or support admin. WordPress roles are site-wide, so an instructor role today is not scoped to an academy \[Inference\].

## Student and parent journey

The visible student path runs from sign-up through a manual payment review to course access; everything after login is unverified.

1. Visit the site and press "Register now", which opens `/start/` with student, parent and instructor cards \[Source\].
2. Optionally take the free placement test at `/level-test/` \[Source\].
3. Register at `/student-registration/` with name, username, email, password and WhatsApp number \[Source\].
4. Browse `/courses/` or the packages pages and add a course or package to the cart \[Source\].
5. At checkout, transfer by InstaPay or Vodafone Cash and upload the receipt; school coupons apply here \[Source\].
6. Staff review the receipt and activate the course within 30 minutes; unclear receipts trigger contact first \[Source\].
7. Learn in the Tutor LMS dashboard: lessons, live lectures, quizzes, up to 2 devices \[Source for limits; screens unseen\].
8. Completion, certificates and progress reports: Requires further investigation.

Parent path: register at `/parent-registration/`, then add children after login; reports, attendance and results are promised but the linking method and channels are unseen \[Source for claims\].

## Teacher and admin journey

Only the teacher application step is visible; course building, student management, orders and reports all happen behind login and need admin access to document.

1. Teacher applies at `/instructor-sign-up/` (name, username, email, password, WhatsApp) \[Source\].
2. Admin reviews and approves the account \[Source: terms\].
3. Teacher builds courses, topics, lessons and quizzes, likely in the Tutor LMS frontend dashboard \[Inference from `tutor/v1`\].
4. Course is linked to a WooCommerce product for sale; who sets the price (teacher or admin) is unknown.
5. Exams may be built in the custom `bsg` tool, which supports publishing results, regrading, allowing retakes and exporting results and students \[Source: routes\].
6. Admin reviews payment receipts and activates enrollments \[Source: terms\].
7. Teacher earnings, withdrawal requests and payouts: Requires further investigation.
8. Reports for teachers and admins: WooCommerce Analytics exists for admins \[Source\]; teacher-facing reports unseen.

## Payments, finance, integrations and reporting

No online payment gateway is visible: money arrives by wallet or instant transfer and is matched to orders by hand. Commission and payouts cannot be seen from outside.

**Payments and finance**

| Item                               | Finding                                                              | Status                          |
| ---------------------------------- | -------------------------------------------------------------------- | ------------------------------- |
| Payment methods                    | InstaPay and Vodafone Cash, receipt upload, manual review \[Source\] | Existing but needs modification |
| Online card or wallet gateway      | None visible                                                         | Missing and needs development   |
| Coupons                            | School coupons at cart \[Source\]                                    | Existing and working            |
| Refunds                            | Policy exists; refunds handled through WhatsApp or email \[Source\]  | Existing but needs modification |
| Teacher commission (40% per brief) | Not on site; likely Tutor LMS earnings settings \[Memory\]           | Requires further investigation  |
| Payouts to teachers                | Unseen                                                               | Requires further investigation  |
| Invoices                           | Unseen                                                               | Requires further investigation  |

**Integrations**

| Integration             | Finding                                                                                   | Status                          |
| ----------------------- | ----------------------------------------------------------------------------------------- | ------------------------------- |
| Zoom or other live tool | Not visible; Tutor LMS Pro has Zoom and Google Meet add-ons \[Memory\]                    | Requires further investigation  |
| Email                   | Collected at sign-up; `wpms` webhook may be a mail plugin                                 | Requires further investigation  |
| WhatsApp                | Phone collected as WhatsApp; support and refunds via WhatsApp; no API integration visible | Existing but needs modification |
| SMS                     | Not mentioned                                                                             | Missing and needs development   |
| Push notifications      | Browser push permission prompt \[Source\]                                                 | Requires further investigation  |
| Mailchimp               | ElementsKit Mailchimp widget route \[Source\]                                             | Requires further investigation  |
| Analytics               | Google Tag Manager \[Source\]                                                             | Existing and working            |
| AI                      | Elementor AI, `bsg/v1/extract`, MCP and abilities endpoints \[Source\]                    | Requires further investigation  |

**Reporting.** WooCommerce Analytics (`wc-analytics`) gives admins sales, orders and coupon reports \[Source\]. `bsg` exports quiz results and students \[Source\]. Teacher revenue, attendance, parent reports and platform KPIs: Requires further investigation.

## Gap analysis against the SaaS target

The SaaS core (tenants, isolation, subscriptions, branding, domains) is entirely missing, while the learning and selling features largely exist but are built for one brand. Of 40 target features: 4 Existing and working, 11 Existing but need modification, 17 Missing, 8 Require further investigation. Because the SaaS is a separate application (Product B), "Existing" means the marketplace proves the workflow and its design can be reused; its code is not carried over.

| Area          | Target feature                                                                          | Classification                  | Reuse or change                                                         |
| ------------- | --------------------------------------------------------------------------------------- | ------------------------------- | ----------------------------------------------------------------------- |
| Multi-tenancy | Tenant model and data isolation at app, API and database level                          | Missing and needs development   | Single site; no tenant column anywhere                                  |
| Multi-tenancy | Tenant resolution by subdomain                                                          | Missing and needs development   | Needs wildcard DNS and tenant routing                                   |
| Multi-tenancy | Custom domains for premium plans                                                        | Missing and needs development   |                                                                         |
| Multi-tenancy | Tenant suspension and reactivation without data loss                                    | Missing and needs development   |                                                                         |
| Onboarding    | Teacher self-registration                                                               | Existing but needs modification | Form exists; must create a tenant and owner                             |
| Onboarding    | Academy creation wizard                                                                 | Missing and needs development   |                                                                         |
| Onboarding    | Admin approval of teachers                                                              | Existing but needs modification | Becomes optional per plan or risk level                                 |
| Branding      | Academy name, logo, colors, landing page                                                | Missing and needs development   | Elementor templates could seed themes                                   |
| Branding      | White label                                                                             | Missing and needs development   |                                                                         |
| Subscriptions | Plans with configurable limits and features                                             | Missing and needs development   |                                                                         |
| Subscriptions | Trial, billing, renewal, upgrade, downgrade                                             | Missing and needs development   |                                                                         |
| Subscriptions | Grace period, read-only, suspension                                                     | Missing and needs development   |                                                                         |
| Subscriptions | Usage metering (students, storage, bandwidth)                                           | Missing and needs development   |                                                                         |
| Roles         | Platform admin roles (super, finance, support, content)                                 | Missing and needs development   | Only WordPress administrator                                            |
| Roles         | Academy roles (owner, admin, assistant, accountant, support)                            | Missing and needs development   |                                                                         |
| Roles         | Student, instructor, parent                                                             | Existing but needs modification | Must become tenant-scoped memberships                                   |
| Courses       | Courses, topics, lessons, bundles, levels                                               | Existing but needs modification | Logic reusable; data must be tenant-owned                               |
| Courses       | Free and paid courses, pricing                                                          | Existing and working            |                                                                         |
| Courses       | Certificates, prerequisites, drip                                                       | Requires further investigation  | Tutor Pro add-ons if licensed                                           |
| Video         | Secure video hosting and per-tenant usage                                               | Requires further investigation  | Video host unknown                                                      |
| Video         | Device limit (2 devices)                                                                | Existing but needs modification | Make it a tenant setting                                                |
| Live          | Scheduled live classes with links and attendance                                        | Requires further investigation  | Tool unknown                                                            |
| Live          | Zoom API integration per tenant                                                         | Missing and needs development   | Unless Tutor Pro Zoom is active                                         |
| Assessment    | Quizzes and auto-grading                                                                | Existing but needs modification | Tutor and `bsg` quizzes; tenant scope needed                            |
| Assessment    | Question banks, assignments                                                             | Requires further investigation  |                                                                         |
| Assessment    | Placement test                                                                          | Existing but needs modification | Per-tenant test content                                                 |
| Students      | Profiles, enrollments, progress                                                         | Existing but needs modification |                                                                         |
| Students      | Parent linking and reports                                                              | Requires further investigation  |                                                                         |
| Commerce      | Cart, checkout, coupons                                                                 | Existing and working            | Per-tenant catalogs needed later                                        |
| Commerce      | Packages and monthly student subscriptions                                              | Existing and working            | Sold as products today                                                  |
| Payments      | Manual receipt payments with review queue                                               | Existing but needs modification | Per-tenant wallet numbers and queues                                    |
| Payments      | Modular gateways on each academy's own merchant account (Paymob, Fawry, Stripe, PayPal) | Missing and needs development   |                                                                         |
| Payments      | Bedaya gateway for collecting SaaS subscription fees                                    | Missing and needs development   |                                                                         |
| Finance       | Optional platform transaction fee per agreement (off by default)                        | Missing and needs development   | Bedaya earns from subscriptions; the marketplace 40% stays in Product A |
| Finance       | Immutable ledger of each academy's sales, gateway fees and refunds                      | Missing and needs development   |                                                                         |
| Finance       | Teacher revenue share inside an institution (reports)                                   | Requires further investigation  | Money settles directly to the academy; Bedaya makes no payouts          |
| Finance       | Refunds workflow                                                                        | Existing but needs modification | Manual today                                                            |
| Communication | Email, WhatsApp, SMS notifications per tenant                                           | Existing but needs modification | WhatsApp manual; SMS missing                                            |
| Reporting     | Academy owner dashboard and Super Admin KPIs                                            | Missing and needs development   | WooCommerce Analytics is single-site                                    |
| Platform      | Audit log, MFA, rate limiting                                                           | Requires further investigation  |                                                                         |

Priority areas named in the brief: data isolation, subscriptions, onboarding, branding and commission are all Missing; payment management is Existing but needs modification.

## Security risks and scalability limits

The largest visible risks are a wide plugin surface, AI and agent endpoints exposed on the public API, and a manual payment process; none has been tested, and no testing was done.

| Risk                                                                                 | Evidence                 | Severity (my estimate) | Next check                                                        |
| ------------------------------------------------------------------------------------ | ------------------------ | ---------------------- | ----------------------------------------------------------------- |
| `mcp` and `wp-abilities` namespaces plus Elementor MCP composer on a production site | API index \[Source\]     | High until reviewed    | Confirm what they expose and who can call them; disable if unused |
| Application passwords enabled                                                        | API index \[Source\]     | Medium                 | Confirm which users hold them; restrict to admins                 |
| Custom `bsg` plugin with public quiz and result routes                               | Routes \[Source\]        | Medium                 | Code review for permission checks, token entropy, rate limits     |
| `bsg` students export route                                                          | Route \[Source\]         | High if unprotected    | Verify it requires admin; I did not call it                       |
| About 15 plugins with REST routes                                                    | API index \[Source\]     | Medium                 | Versions, update cadence, known vulnerabilities                   |
| Manual receipt payments                                                              | Terms \[Source\]         | Medium                 | Fraud handling, receipt storage privacy                           |
| Personal data of minors and parents                                                  | Sign-up forms \[Source\] | High (privacy)         | Privacy policy, access logs, retention                            |
| Backups and recovery                                                                 | Unknown                  | Unknown                | Ask hosting provider                                              |

Scalability \[Inference\]: a single WordPress database with heavy postmeta queries, Elementor pages and WooCommerce orders typically slows under many concurrent students, especially during live lecture peaks. This matters for Product A only, since Product B gets its own stack.

## Recommended SaaS architecture

Build مَعين — M3een (Product B) as a new modular monolith with its own codebase, database, login, storage and deployment, fully separate from the WordPress marketplace (Product A), which stays unchanged. This follows the updated project instructions and replaces the earlier idea of moving the marketplace in as the first tenant.

| Decision                   | Recommendation                                                                                                                                                                                        |
| -------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Application shape          | Modular monolith: tenancy, identity and roles, billing, academy and branding, courses and video, live sessions, assessments, students and parents, payments, notifications, reporting, platform admin |
| Tenant types               | Individual teacher academy; institution with branches, departments, teaching assistants and parents                                                                                                   |
| Isolation                  | Shared PostgreSQL database, `tenant_id` on every tenant row, row-level security, tenant taken from host and session only; data layer ready to move a tenant to a dedicated database                   |
| Tenant access              | `name.m3een.io` style subdomains with wildcard DNS and TLS; custom domains with automatic certificates on premium plans                                                                               |
| Identity                   | Own auth service in Product B, MFA for staff, tenant-scoped role memberships with permissions stored as data                                                                                          |
| Student payments           | Pluggable gateway adapters (Paymob, Fawry, Stripe, PayPal) using each academy's own merchant credentials, stored encrypted; manual receipt method kept for local wallets; no card data stored         |
| Bedaya revenue             | Subscriptions, add-ons and custom domains, billed through Bedaya's own gateway; optional transaction fee only by agreement                                                                            |
| Plan enforcement           | Entitlements per plan checked server-side; usage metered per tenant; expiry leads to grace, read-only, suspension, never deletion                                                                     |
| Video and files            | Managed video host with signed URLs and per-tenant storage prefixes                                                                                                                                   |
| Integration with Product A | Optional, later, over APIs (for example listing academy courses in the marketplace)                                                                                                                   |
| Stack                      | To choose with the team in P1; a common fit is Laravel or NestJS with PostgreSQL, Redis queues and object storage \[Opinion\]                                                                         |

## Phased roadmap

The proposed roadmap runs P0 to P9 at roughly 44 to 61 person-weeks, about 15 to 20 calendar weeks for a team of three developers working in parallel. All effort figures are my rough estimates \[Opinion\] and will be revised after P0 and the stack choice; phase names should be checked against the P0 to P9 list in the project instructions, which I have not seen in full.

| Phase                           | Scope                                                                                                                 | Depends on | Priority | Effort (person-weeks) |
| ------------------------------- | --------------------------------------------------------------------------------------------------------------------- | ---------- | -------- | --------------------- |
| P0 Audit                        | Finish this audit with code, admin and database access                                                                | Access     | Must     | 1 to 2                |
| P1 Architecture and design      | Stack, data model, tenancy and RLS design, API conventions, design system with RTL, approval                          | P0         | Must     | 2 to 3                |
| P2 Foundation                   | Tenants, auth with MFA, roles and permissions, audit log, isolation test suite in CI                                  | P1         | Must     | 6 to 8                |
| P3 Subscriptions                | Plans, entitlements, trial, billing via Bedaya gateway, grace, read-only, suspension                                  | P2         | Must     | 4 to 6                |
| P4 Onboarding and branding      | Sign-up wizard, academy creation, logo, colors, landing page, subdomains; custom domains                              | P2, P3     | Must     | 3 to 5                |
| P5 Learning core                | Courses, lessons, bundles, video host, enrollments, progress, students, parents, institution branches and departments | P2         | Must     | 8 to 10               |
| P6 Student payments             | Gateway adapters on academy merchant accounts, manual receipt queue, cart, coupons, orders, invoices, refunds, ledger | P5         | Must     | 6 to 8                |
| P7 Live, assessments, messaging | Zoom integration and attendance, quizzes, question banks, assignments, email, WhatsApp and SMS                        | P5         | Should   | 6 to 8                |
| P8 Reporting, admin, hardening  | Owner and Super Admin dashboards, security and load testing, RTL and mobile testing, backups                          | P6, P7     | Must     | 5 to 7                |
| P9 Pilot and launch             | Pilot academies, payment gateway activation, docs, support process, production go-live with approval                  | P8         | Must     | 3 to 4                |

Totals: low 1+2+6+4+3+8+6+6+5+3 = 44; high 2+3+8+6+5+10+8+8+7+4 = 61. Calendar: 44 / 3 = about 15 weeks and 61 / 3 = about 20 weeks, before contingency. P4, P5 and P7 can run partly in parallel once P2 is done.

## Access needed and sources

To move the 8 "Requires further investigation" items and the database section to verified findings, I need read-only copies, not production credentials.

- [ ] A full site backup (the `wp-content` folder, or at least `plugins` and `themes`, including the `bsg` plugin) placed in the approved folder `E:\LearningHub`
- [ ] A database export (SQL dump), ideally with personal data masked, in the same folder
- [ ] Screenshots or exports of Tutor LMS settings (monetization, earnings and commission, withdrawals, add-ons) and WooCommerce payment and email settings
- [ ] Hosting details: provider, PHP and WordPress versions, backup schedule
- [ ] Which live class tool is used and on whose account
- [ ] No checks will be run against the live site: bedayaonline.com stays untouched, and Product B is built from scratch

Sources opened on 9 December 2026: [home](https://bedayaonline.com/), [courses](https://bedayaonline.com/courses/), [start](https://bedayaonline.com/start/), [instructor sign-up](https://bedayaonline.com/instructor-sign-up/), [parent registration](https://bedayaonline.com/parent-registration/), [level test](https://bedayaonline.com/level-test/), [mid-year packages](https://bedayaonline.com/mid-year/), [terms](https://bedayaonline.com/terms-and-conditions/), [REST API index](https://bedayaonline.com/wp-json/). Related: [product plan v0.1](https://claude.ai/artifact/Uiw1eGZ9qj7qczc3i3xZ72).
