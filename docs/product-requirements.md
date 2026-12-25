# Product requirements document: مَعين — M3een

Deliverable 1. Version 0.1, 14 December 2026. Requirements come from the project instructions (the person's brief) and
the decisions recorded since. The **Status** column is checked against the code in `main`: **Built** (with automated
tests), **Partial**, **Not built**. "Sandbox" means built but not yet tried with the provider's real test account.

## 1. Vision

M3een (m3een.io) lets individual teachers and educational institutions run their own branded online academy, take
student payments into their own merchant accounts, and manage teaching, exams, live classes and families in one place.
Bedaya earns from SaaS subscriptions and optional services, not from student payments.

M3een is a new product, fully separate from the existing Bedaya marketplace (bedayaonline.com), which keeps running
unchanged. Any future link between the two is optional and API-based.

## 2. Customers and users

| Customer                         | Needs                                                                       |
| -------------------------------- | --------------------------------------------------------------------------- |
| Individual teachers and tutors   | A ready academy fast, own brand, own payments, simple course and exam tools |
| Training providers and academies | Several teachers and assistants, coupons, analytics, live classes           |
| Educational centers and schools  | Branches, departments, staff roles, parents, attendance, reports by branch  |
| Bedaya staff                     | Run the platform: academies, plans, billing, support, monitoring            |

| User role                     | Where                 | Summary                                                             |
| ----------------------------- | --------------------- | ------------------------------------------------------------------- |
| Owner                         | Academy               | Everything in the academy, including plan, gateways, domains, roles |
| Academy admin, branch manager | Academy (institution) | Run the academy or one branch                                       |
| Teacher, teaching assistant   | Academy               | Courses, exams, classes, live sessions in their scope               |
| Accountant, support staff     | Academy (institution) | Orders, refunds, reports; student support                           |
| Student                       | Academy               | Learn, take exams, pay, certificates                                |
| Parent                        | Academy               | Follow linked children, link with a code, pay for a child           |
| Super Admin, Finance, Support | admin.m3een.io        | Platform operation                                                  |

Full matrix: `docs/roles-and-permissions.md`.

## 3. Business model

| Requirement                                                                                                             | Status                                      |
| ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| Monthly and annual subscriptions                                                                                        | Built (draft prices)                        |
| Feature-based and capacity-based plans (students, courses, teachers, staff, storage, bandwidth, live sessions, domains) | Built; bandwidth not metered                |
| Add-ons (storage, students, and other units)                                                                            | Built                                       |
| Premium features: advanced reports, marketing tools, API access, white label                                            | Built as plan features                      |
| Enterprise contracts, negotiated prices and limits, manual subscriptions                                                | Built                                       |
| Student payments to the academy's own merchant account                                                                  | Built (Sandbox)                             |
| No mandatory commission; optional configurable model for later                                                          | Built (`NoCommission` default, policy hook) |
| Separate ledgers for academy revenue and Bedaya revenue                                                                 | Built                                       |

## 4. Functional requirements

### 4.1 Tenancy and identity

| Requirement                                                                       | Status                             |
| --------------------------------------------------------------------------------- | ---------------------------------- |
| Individual teacher and institution tenant types                                   | Built                              |
| Academy sign-up with live address check; academy ready on creation                | Built                              |
| One M3een login across academies; a person may belong to several academies        | Built                              |
| Two-factor sign-in; required for staff, configurable for owners                   | Built                              |
| Roles as data with scopes; custom roles for institutions; no privilege escalation | Built                              |
| Staff invitations by e-mail                                                       | Built                              |
| Branches and departments                                                          | Built                              |
| Isolation at API, application, database, files, reports, jobs                     | Built (`docs/tenant-isolation.md`) |
| Dedicated database for enterprise tenants                                         | Not built (schema ready)           |

### 4.2 White-label academy

| Requirement                                                     | Status                                                                              |
| --------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Name, logo, favicon, colours, fonts                             | Built                                                                               |
| Custom homepage, about and contact pages, in Arabic and English | Built (blocks; no images in pages yet)                                              |
| Branded catalogue, student portal, login, certificates          | Built                                                                               |
| `name.m3een.io` subdomain                                       | Built                                                                               |
| Custom domain with DNS verification and automatic SSL           | Built; SSL provider not enabled in production yet                                   |
| Configurable e-mail identity                                    | Partial: academy name and reply-to; sending from the academy's own domain not built |
| Hide "Powered by M3een" by plan                                 | Built                                                                               |

### 4.3 Learning (LMS)

| Requirement                                                                | Status                                              |
| -------------------------------------------------------------------------- | --------------------------------------------------- |
| Courses, sections, categories, subjects                                    | Built                                               |
| Recorded lessons with protected video streaming                            | Built (Sandbox for Bunny Stream)                    |
| Text and downloadable file lessons, resources                              | Built                                               |
| Course packages (bundles) and pricing                                      | Built                                               |
| Prerequisites, drip, sequential progression, access periods                | Built                                               |
| Certificates with templates and public verification                        | Built (browser print to PDF)                        |
| Student profiles, parents and guardians, enrollment, progress              | Built                                               |
| Attendance (manual and from Zoom)                                          | Built                                               |
| Device limits                                                              | Built                                               |
| Teacher profiles, course assignments, schedules, classes                   | Built                                               |
| Question banks; single, multiple, true/false, short, essay, file questions | Built                                               |
| Quizzes, exams, assignments; time limits, attempts, windows, shuffling     | Built                                               |
| Automatic and manual grading, feedback, results release, analytics         | Built; partial credit for multiple choice not built |
| Live sessions with the academy's own Zoom; any meeting link                | Built (Sandbox for Zoom)                            |
| Meeting scheduling, reminders, attendance, recordings                      | Built                                               |

### 4.4 Communication

| Requirement                                                         | Status                     |
| ------------------------------------------------------------------- | -------------------------- |
| In-app notifications and e-mail with personal preferences           | Built                      |
| Announcements to academy, students, parents, staff, course or class | Built                      |
| SMS on the academy's own Twilio                                     | Built (Sandbox)            |
| WhatsApp on the academy's own Cloud API number                      | Built (Sandbox)            |
| Egyptian quiet hours for SMS marketing                              | Built (no public holidays) |
| M3een-provided message credits                                      | Not built (decided later)  |

### 4.5 Payments (students → academy)

| Requirement                                                 | Status          |
| ----------------------------------------------------------- | --------------- |
| Modular gateways: Paymob, Fawry, Stripe, PayPal             | Built (Sandbox) |
| Encrypted credentials, account verification                 | Built           |
| Hosted checkout; no card data stored                        | Built           |
| Signed webhooks, idempotency, retries, audit                | Built           |
| Server-side confirmation only; automatic enrollment         | Built           |
| Refunds, reconciliation, failed transactions, reports, CSV  | Built           |
| Coupons                                                     | Built           |
| Manual receipts (InstaPay, wallets) with staff review queue | Built           |
| Parents paying for a child                                  | Built           |

### 4.6 Subscriptions (academy → Bedaya)

| Requirement                                                              | Status                    |
| ------------------------------------------------------------------------ | ------------------------- |
| Plans: Free Trial, Basic, Professional, Business, Enterprise             | Built (prices are drafts) |
| Registration, trial, activation, billing, renewal                        | Built                     |
| Upgrade with credit, scheduled downgrade, add-ons                        | Built                     |
| Failed payment, grace, read-only, suspension, cancellation, reactivation | Built                     |
| Expired subscriptions never delete data                                  | Built                     |
| Bedaya's own gateway; bank and cash recorded by staff                    | Built (Sandbox)           |
| Card-on-file automatic renewal, invoice PDF, VAT                         | Not built                 |

### 4.7 Super Admin

| Requirement                                                           | Status                                   |
| --------------------------------------------------------------------- | ---------------------------------------- |
| Tenant management, individual and institution accounts                | Built                                    |
| Plans, billing, revenue, payment monitoring                           | Built                                    |
| Academy status, custom domains, storage and usage                     | Built (bandwidth not metered)            |
| Support tickets                                                       | Built (no attachments or e-mail channel) |
| Audit logs, security monitoring                                       | Built (no alerting)                      |
| Platform configuration, feature entitlements                          | Built                                    |
| Safe support access: owner-approved, time-limited, read-only, audited | Built                                    |

### 4.8 Analytics and growth

| Requirement                                                          | Status                  |
| -------------------------------------------------------------------- | ----------------------- |
| Academy analytics (visits, students, enrollments, conversion, sales) | Built                   |
| Tracking links, Google Analytics, Meta Pixel                         | Built                   |
| Outgoing webhooks, academy API                                       | Built (read-mostly API) |
| Placement test, reviews, lesson Q&A, library, announcement bar       | Built                   |
| Students at risk, weak topics (rules, no AI)                         | Built                   |

### 4.9 AI features (Phase 3, opt-in per academy)

| Requirement                                                      | Status                                  |
| ---------------------------------------------------------------- | --------------------------------------- |
| Provider, academy switch, credits per plan, daily cap, usage log | Built; off until M3een's API key is set |
| Question drafts, essay feedback, transcripts and summaries       | Built (simulated answers only)          |
| Study assistant, parent weekly summary, next-course suggestions  | Built (simulated answers only)          |
| Arabic quality review of AI output with a teacher                | Not started                             |

## 5. Non-functional requirements

| Requirement                | Target                                                  | Status                                                        |
| -------------------------- | ------------------------------------------------------- | ------------------------------------------------------------- |
| Arabic first, RTL, English | Every screen                                            | Built; visual RTL review pending                              |
| Mobile responsive          | Student and owner screens usable on phones              | Built with responsive layout; manual check pending            |
| Security                   | No cross-tenant access; OWASP basics; secrets encrypted | Built; external scan pending (`docs/security-test-report.md`) |
| Availability and recovery  | Off-site backups, quarterly restore drill               | Designed (`docs/deployment.md`); not running on staging       |
| Performance                | Load test before launch                                 | Not started                                                   |
| Observability              | Logs, heartbeat, uptime                                 | Partial (heartbeat hook; no error tracking service yet)       |

## 6. Out of scope for v1

Rewriting or migrating the Bedaya marketplace; moving marketplace users automatically; native mobile apps; a public
marketplace of M3een academies.

## 7. Open decisions

- Final prices, limits, trial length and grace periods (drafts in staging).
- Which gateways launch first (Paymob and Fawry built first).
- Production hosting (decided after sandbox runs).
- When to offer M3een-provided SMS/WhatsApp credits.
- AI credit allowances per plan, the credit add-on price and the transcription price per minute (drafts).
