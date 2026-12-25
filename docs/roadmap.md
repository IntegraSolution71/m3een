# Implementation roadmap and tracker

Deliverable 11. The phases from the project instructions, what each delivered, and what remains before commercial launch.
Status values follow the project tracker: Not Started, In Progress, Completed, Blocked, Pending Approval.

## Phases

| Phase | Scope                                                             | Pull requests                              | Status                                              |
| ----- | ----------------------------------------------------------------- | ------------------------------------------ | --------------------------------------------------- |
| P0    | Product discovery and audit of bedayaonline.com (public evidence) | `docs/marketplace-audit.md`                | Completed (code and database access never provided) |
| P1    | Architecture and infrastructure design                            | Phase 1 design doc, `docs/architecture.md` | Completed (approved 9 Dec 2026)                     |
| P2    | Multi-tenant foundation and identity                              | #2                                         | Completed                                           |
| P3    | Tenant provisioning and white-label academy                       | #3                                         | Completed                                           |
| P4    | LMS core: courses, people, exams, live and notifications          | #4, #5, #6, #7                             | Completed                                           |
| P5    | Teacher-owned payment integrations                                | #8, #10                                    | Completed (sandbox runs pending)                    |
| P6    | SaaS subscription and billing                                     | #9                                         | Completed (prices pending approval)                 |
| P7    | Super Admin and institutional features                            | #12                                        | Completed                                           |
| P8    | Analytics, marketing, messaging, webhooks                         | #13                                        | Completed (provider sandbox pending)                |
| P9    | Security testing, deployment, staging                             | #14, #15, #16, #17                         | In Progress                                         |
| UI    | New design, academy website, five website templates               | #19, #21                                   | Completed                                           |
| PL1   | Post-launch Phase 1: Egypt-market readiness                       | #22 to #26                                 | Completed (sandbox runs pending)                    |
| PL2   | Post-launch Phase 2: 14 learning and growth features              | #27 to #40, fix #41                        | Completed (provider sandbox pending)                |
| PL3   | Post-launch Phase 3: insights and AI                              | #42 to #50                                 | Completed; AI off until API key, prices pending     |
| Docs  | Documentation set (this folder), v0.2 manuals and PDFs            | #18, this update                           | In Progress                                         |

## Launch checklist (P9)

| Item                                                                                | Status           | Needs                                                  |
| ----------------------------------------------------------------------------------- | ---------------- | ------------------------------------------------------ |
| Security review of phases 2 to 8, fixes SEC-01 to SEC-08                            | Completed        | —                                                      |
| Staging deployed (pre-launch mode on m3een.io)                                      | Completed        | —                                                      |
| Real e-mail from staging (info@m3een.io)                                            | Completed        | —                                                      |
| Sandbox runs: Paymob, Fawry, Stripe, PayPal, Bedaya billing, Zoom, Twilio, WhatsApp | Blocked          | Test accounts from the person (`docs/sandbox-runs.md`) |
| Sandbox runs: CEQUENS, SMS Misr, Google sign-in client                              | Blocked          | Accounts and a Google OAuth client                     |
| AI: API key on the server, approved credit prices, Arabic review of output          | Pending Approval | Anthropic key, Bedaya decision, Arabic reviewer        |
| Security review of PRs 19 to 50                                                     | Not Started      | —                                                      |
| Staging on latest `main` (`41fdfb9`)                                                | Pending Approval | Person runs the deploy command sent on 21 Dec          |
| Bunny Stream library                                                                | Blocked          | Bunny account                                          |
| S3-compatible bucket for files and off-site backups                                 | Blocked          | Payment method for the storage provider                |
| Restore drill                                                                       | Not Started      | Backups first                                          |
| Cloudflare for SaaS for custom domains                                              | Not Started      | Cloudflare setting and API token                       |
| Approved prices and plan limits                                                     | Pending Approval | Bedaya decision                                        |
| Load test                                                                           | Not Started      | Staging with realistic data                            |
| External security scan                                                              | Not Started      | Staging stable                                         |
| Manual RTL and mobile review                                                        | Completed        | PR #26 pass; repeat for features added after it        |
| Move testing off m3een.io, wipe test data                                           | Not Started      | Before public launch                                   |
| Production hosting decision and setup                                               | Pending Approval | After sandbox runs                                     |
| Production deploy                                                                   | Not Started      | Explicit approval                                      |

## After launch (not scheduled)

Partial credit, own-domain e-mail, invoice PDF and VAT, Egyptian e-invoices, card-on-file renewals, bandwidth metering, M3een message credits, API write endpoints and token screen, dedicated
databases for enterprise academies, optional API link to the Bedaya marketplace.
