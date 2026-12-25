# M3een Administrator Manual (Super Admin console)

Version 0.2 (staging), December 2026. Arabic version: [../ar/admin-manual.md](../ar/admin-manual.md).

This manual is for Bedaya staff who run M3een from **admin.m3een.io**. It covers what the console does today. Features
that are planned but not built are listed at the end so nobody promises them to a customer.

## 1. Who can use the console

The console is only for M3een staff. Academy owners, teachers and students can never open it, even if they have an
account.

There are three staff roles. Each page below says which roles see it.

| Role                       | Typical person   | Main jobs                                                               |
| -------------------------- | ---------------- | ----------------------------------------------------------------------- |
| Super Admin (المدير العام) | Product owner    | Everything except recording payments: academies, plans, settings, audit |
| Finance (المالية)          | Accountant       | Invoices, payments, refunds, revenue, usage                             |
| Support (الدعم)            | Customer support | Tickets, domains, payment monitoring, audit log, security monitoring    |

### Giving someone a staff role

Staff roles are given on the server, not in the console. The person first creates a normal M3een account on
app.m3een.io and verifies their e-mail. Then a server operator runs:

```
php artisan m3een:staff person@example.com super_admin   # or finance, support
php artisan m3een:staff person@example.com --revoke        # removes staff access
```

### Signing in

1. Open **admin.m3een.io** and sign in with your M3een e-mail and password.
2. Two-factor sign-in is **required for every staff member**. The first time, you are sent to
   **Settings → Security** to turn it on: press **Enable 2FA**, scan the QR code with an authenticator app (Google
   Authenticator, Microsoft Authenticator, 1Password and similar), type the 6-digit code, and save the recovery codes
   somewhere safe.
3. From then on, each sign-in asks for the 6-digit code (or one recovery code).

## 2. The menu

| Menu item (English / Arabic)                | Who                                | What it is for                                    |
| ------------------------------------------- | ---------------------------------- | ------------------------------------------------- |
| Academies / الأكاديميات                      | All staff                          | Directory of every academy, one academy's details |
| Support tickets / تذاكر الدعم               | Super Admin, Support               | The ticket desk                                   |
| Domains / النطاقات                          | All staff                          | Every custom domain and its state                 |
| Usage and storage / الاستهلاك والتخزين        | All staff                          | Each academy's usage against its plan             |
| Payment monitoring / مراقبة المدفوعات       | All staff                          | Totals and health of academies' payment gateways  |
| Plans / الباقات                             | Super Admin (edit), Finance (view) | Plan catalogue, add-ons, billing rules            |
| Academy subscriptions / اشتراكات الأكاديميات | Super Admin, Finance               | Each academy's subscription, invoices, terms      |
| M3een revenue / إيرادات معين                | Super Admin, Finance               | Bedaya's own revenue ledger                       |
| Platform audit log / سجل تدقيق المنصة       | Super Admin, Support               | Who did what on the platform                      |
| Security monitoring / المراقبة الأمنية       | Super Admin, Support               | Failed sign-ins and security events               |
| Platform settings / إعدادات المنصة          | Super Admin                        | Sign-up rules, notices, support e-mail            |

The language switcher (Arabic / English) is at the top of every page.

## 3. Academies

![Academies](../images/admin-academies.png)

**Academies** lists every academy with its address (`name.m3een.io`), type (individual teacher or institution), owner,
plan, subscription state and simple counts.

Open an academy to see its details. From there:

- **Create an academy for a customer** (Super Admin only). Enter the owner's e-mail, the academy name, the address
  (`slug`, 3 to 63 lowercase letters, digits or dashes) and the type. The owner must already have an M3een account; if
  not, ask them to sign up on app.m3een.io first.
- **Suspend or reactivate** (Super Admin only). Suspending needs a reason. A suspended academy shows a notice page to
  its visitors and students. Its owner can still sign in, open **Plan and billing** and **M3een support**. Suspending
  never deletes any data. Reactivating puts the academy back in whatever state its subscription dates say.

### Safe support access

Staff cannot see inside an academy (its students, courses, orders) unless the academy's owner allows it.

1. On the academy page, ask for support access. Give a reason (at least 10 characters) and the number of hours you
   need. An academy can have only one open request.
2. The owner gets a notification and answers on their **Support access** page. They may approve for fewer hours,
   decline, or revoke at any time.
3. While access is in force you get a **read-only** view of five sections: members, courses, orders, payment gateway
   connections (never their secret keys) and the academy's audit log. You cannot change anything.
4. Every page you open is written to the academy's own audit log under your name, and the owner can see it.
5. Access ends by itself when the hours run out. The longest grant is set in Platform settings (default 72 hours,
   maximum 168).

There is no "log in as the customer" feature.

## 4. Support tickets

Academy owners and admins open tickets from **M3een support** in their academy.

- The desk lists open, answered and closed tickets. The first staff member who replies becomes the assignee.
- **Reply** sends a message the academy sees. The academy sees the sender as "M3een support", not your name.
- **Internal note** is visible to staff only.
- Change status and priority on the ticket. The person who opened the ticket is notified in the app (and by e-mail if
  their notification settings allow it) when staff reply.
- Tickets have no attachments and cannot be opened or answered by e-mail yet.

## 5. Domains

Lists every custom domain that academies have added: host, academy, state (pending, verified, failed), last check and
last error. Super Admin and Support can press **check again** on one domain. Domains are also checked automatically
every five minutes.

How an academy connects a domain (so you can help them): they add the domain on their **Domains** page, then add two
DNS records at their DNS provider:

- `TXT _m3een-verify.<their domain>` with the token shown on the page (proves ownership);
- `CNAME <their domain>` → `customers.m3een.io` (sends visitors to M3een).

## 6. Usage and storage

Shows each academy's use against its plan: active students, published courses, teachers, other staff, storage, live
sessions this month, custom domains. Streaming bandwidth is **not metered yet** and always shows 0.

## 7. Payment monitoring

Shows, per academy, totals of student payments and the health of each connected gateway (last error, failed webhooks).
It never shows card details, students' names or gateway secret keys. Student payments go to the academy's own merchant
account; M3een never holds that money.

## 8. Plans and billing (how Bedaya charges academies)

### Plans

![Plans](../images/admin-plans.png)

**Plans** holds the catalogue: Free Trial, Basic, Professional, Business, Enterprise.

> The prices and limits in staging are **drafts** (Trial 14 days; Basic 699 EGP/month; Professional 1,799 EGP;
> Business 4,999 EGP; Enterprise by agreement; a year costs 10 months). They are not approved for launch.
>
> AI credits per month are drafts too: Trial 50, Basic 200, Professional 1,000, Business 3,000, Enterprise 10,000, and
> an add-on of 1,000 credits a month (draft price EGP 750 a month). One credit is US$0.01 of AI model cost.

Super Admin can change, per plan: names (Arabic and English), public or hidden, prices per currency and interval, and
each limit (students, courses, teachers, staff, storage, bandwidth, live sessions, custom domains, advanced reports,
marketing tools, API access, hiding "Powered by M3een", AI features, AI credits per month). An empty limit means unlimited. Add-ons (extra units of one
limit) and the billing rules (trial days, grace days, read-only days, renewal notice days, invoice due days, warning
percent, currency) are on the same page. A change applies to the next invoice; an invoice already issued never changes.

### Academy subscriptions

Open one academy's subscription to see its plan, state, period, invoices and payments.

Subscription states:

| State     | What the academy can do                                                                  |
| --------- | ---------------------------------------------------------------------------------------- |
| Trialing  | Everything                                                                               |
| Active    | Everything                                                                               |
| Past due  | Everything, during the grace days                                                        |
| Read-only | Everyone can view. Students can still learn and submit work. Staff cannot change things. |
| Suspended | A notice page. The owner can still pay and open support.                                 |
| Cancelled | A notice page. The owner can still pay and open support.                                 |

**Nothing is ever deleted** when a subscription ends.

Staff actions (each is written to the audit log):

- **Terms** (Super Admin): set manual or enterprise terms and a negotiated price.
- **Negotiated limits** (Super Admin): override one limit for one academy, with a reason and an optional expiry.
- **Trial** and **period** changes, and **lock / unlock** (Super Admin).
- **Issue an invoice** for services, **record a bank or cash payment**, **void** an invoice, **review** a flagged
  invoice, **record a refund** (Finance). A refund is only a ledger entry; the money itself is returned in the gateway
  dashboard or by bank transfer.

Invoices are flagged for review when an academy underpays, overpays, pays twice or pays a void invoice. They are never
accepted or dropped silently.

### M3een revenue

Bedaya's own ledger by month, currency and type (subscription, add-on, service). It is separate from the academies'
revenue and cannot be edited or deleted.

## 9. Platform audit log and security monitoring

- **Platform audit log**: platform-level events (academy created or suspended, plan and settings changes, staff
  actions). Events inside academies stay in each academy's own log.
- **Security monitoring**: failed sign-ins and other security events read from the audit log. There is no alerting or
  IP blocking yet.

## 10. Platform settings (Super Admin)

![Platform settings](../images/admin-settings.png)

- New academies open or closed.
- Which academy types can sign up by themselves (individual teacher, institution).
- The support e-mail shown to academies.
- A notice shown at the top of every page, in Arabic and English (for example planned maintenance).
- The longest support access grant.
- **Show plan prices on the M3een website**: the plans section on app.m3een.io shows prices only when this is ticked.
  Leave it off until prices are approved.

Every change is written to the platform audit log.

## 11. The M3een website

app.m3een.io is M3een's own public website: features, plans (prices only when shown, see section 10), a showcase of
academies that chose to appear in it, and FAQ.

![The M3een website](../images/central-home.png)

## 12. Switches on the server

Some platform features are turned on in the server's settings file, not in the console. A server operator pastes the
secret values on the server; nobody types them into a chat or a ticket.

| Feature              | Setting                                                   | State on staging                   |
| -------------------- | --------------------------------------------------------- | ---------------------------------- |
| AI features          | `M3EEN_AI_PROVIDER=anthropic` + `M3EEN_ANTHROPIC_API_KEY` | Off (no key yet)                   |
| Continue with Google | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`                | Off (no Google sign-in client yet) |
| Lesson video         | Bunny Stream keys                                         | Test video service                 |
| Customer domains SSL | Cloudflare for SaaS                                       | Not connected                      |

While AI is off, academies see "AI is not set up on M3een yet" on their AI page, and no AI feature appears to
students. Usage per academy appears on each academy's AI page; prompts and answers are never stored.

## 13. Not available yet

- Logging in as a customer (impersonation): not planned; use support access.
- Ticket attachments and e-mail tickets.
- Automatic card charging for renewals (owners pay each invoice, or staff record payments).
- Bandwidth metering from the video provider.
- Finance proposing plan overrides for approval.
- Alerts and IP blocking in security monitoring.
- An AI usage page across all academies in the console.
- On staging: online payment of M3een invoices is not configured, so record bank or cash payments by hand.
