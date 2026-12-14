# Phase 8: Analytics, marketing and messaging

Builds on phases 2 to 7 (`docs/phase-2-foundation.md` to `docs/phase-7-admin-institutions.md`). Four parts, all on the
academy's own host:

1. **Analytics** (`/manage/analytics`): visits, new students, enrollments, conversion, sales, a daily chart, top
   courses, coupon and link results, CSV export.
2. **Marketing** (`/manage/marketing`): coupons, tracking links (`/go/{slug}`), and the academy's own Google Analytics
   and Meta Pixel ids.
3. **SMS and WhatsApp** (`/manage/messaging`): the academy connects its own Twilio account (SMS) and its own WhatsApp
   Cloud API number (Meta). Members opt in per channel on their notification page.
4. **Outgoing webhooks** (`/manage/webhooks`): signed HTTPS calls to the academy's own systems.

It also carries the decision of 2026-12-14: **read-only academies still let students submit work**.

## Decisions

- **Messaging accounts (decided 2026-12-14):** each academy connects its own accounts now. Every delivery row records
  `via` (`academy` today) so an M3een-provided account sold as message credits can be added later (`via = platform`)
  without changing the tables.
- **Read-only academies (decided 2026-12-14):** students may start, save and submit exams, upload answer files,
  complete and watch lessons, and change their own notification settings. Everything else that writes is still refused
  with 423 (`EnsureAcademyIsUsable::STUDENT_WORK`).
- **Page views are counted first-party**, one row per academy, page and day (`page_views_daily`), without cookies or
  personal data. Bots, staff, partial Inertia reloads and non-GET requests are not counted.
- **The academy's own pixels load only on its public site pages** (home, course, bundle and other `site.*` pages),
  never on learning, account or management pages, and only while its plan includes marketing tools.

## New tables

| Table                | Purpose                                                                                                     |
| -------------------- | ----------------------------------------------------------------------------------------------------------- |
| `page_views_daily`   | Views per day for the home page, a course or a bundle. Upserted, no personal data.                          |
| `coupons`            | Code (unique per academy), percent (1 to 100) or fixed amount in one currency, target, limits, dates.       |
| `coupon_redemptions` | One per coupon and student. Append-only, except linking the order once it is paid.                          |
| `marketing_links`    | Slug, target (home, course, bundle), UTM values, click count.                                               |
| `message_deliveries` | One SMS or WhatsApp message per notification and channel: status, provider id, masked number, hold time.    |
| `webhook_endpoints`  | HTTPS address, chosen events, encrypted signing secret, failures in a row, switched-off time.               |
| `webhook_deliveries` | Each call: event, payload, status (pending, delivered, failed), attempts, response code, next attempt time. |

Changed tables: `orders` (+ `coupon_id`, `marketing_link_id`), `enrollments` (source `coupon`), `academy_settings`
(+ `ga_measurement_id`, `meta_pixel_id`, validated by pattern), `integration_accounts` (+ providers `twilio` and
`whatsapp`, `settings`, `is_enabled`), `notification_preferences` (+ `sms_opted_in_at`, `whatsapp_opted_in_at`),
`announcements` (+ `send_messages`).

Every new table has `tenant_id`, forced row-level security, and composite foreign keys to the same academy's rows. The
scheduler reads due rows through two `SECURITY DEFINER` functions that return ids only:
`m3een_due_message_deliveries(limit, now)` and `m3een_due_webhook_deliveries(limit, now)`. The time is passed in from
the application so both use the same clock.

## Coupons

- A coupon is checked when the order is created, under a row lock, and counted when it is used. Pending unpaid orders
  count towards `max_uses` until they expire, so a limited coupon cannot be oversold.
- A 100% coupon (or any coupon that brings the price to zero) enrolls the student straight away, with source
  `coupon`, and records the redemption. No gateway is involved.
- A coupon that has been used keeps its code, kind, value and target; only its dates, limits and description change.
  Deleting a used coupon pauses it instead, so reports stay correct.
- Creating coupons and links needs the plan's `marketing_tools` feature. Existing ones keep working after a downgrade.

## Tracking links

`/go/{slug}` counts the click, sets a 30-day first-party cookie, and redirects to the target with its UTM values. An
order created while the cookie is set records the link. A paused or unknown slug goes to the academy home page.

## Analytics

Owners and staff with `reports.view` see the page; branch-limited staff see their branches only. Money figures need the
same permission as order reports. Coupon and link tables are shown only to staff who see the whole academy. CSV export
needs `exports.run` and the plan's `advanced_reports` feature, and is written to the audit log. The period is up to
365 days (default 30).

## SMS and WhatsApp

- **Twilio:** Account SID, auth token, and either a Messaging Service SID or a sender (number or alphanumeric id).
  Messages are sent with a status callback; callbacks are checked with Twilio's `X-Twilio-Signature`.
- **WhatsApp Cloud API:** access token, app secret, phone number id, and an **approved template** with three body
  values: academy name, notification title, link. Meta's subscription handshake uses a verify token M3een generates;
  status callbacks are checked with `X-Hub-Signature-256`.
- Credentials are encrypted and never sent to the browser. Connecting needs `settings.manage` and a recent password.
  The account is checked against the provider when saved.
- Messages go only to members who opted in for that channel and have a valid mobile number, and only for the types in
  `config('m3een.messaging.types')` (live sessions, grading, results, payments, refunds) unless an announcement is sent
  with "Also send by SMS and WhatsApp". Types a member muted for e-mail are not sent either.
- Message text uses the member's language (Arabic by default).
- **Egypt marketing rules for SMS:** announcements to Egyptian numbers are held outside 09:00 to 21:00 Cairo time and
  on Fridays and Saturdays; `m3een:messages-release` (every 5 minutes) sends them when the window opens.
- Status only moves forward (queued → sent → delivered → read, or failed).

## Outgoing webhooks

- Events: `order.paid`, `order.refunded`, `enrollment.created`, `student.joined`, `results.released`, plus a manual
  `ping`. Needs the plan's `api_access` feature (Business and Enterprise); endpoints stop sending after a downgrade.
- Up to 5 endpoints per academy. HTTPS only, ports 443 or 8443, no user name or password in the address, and the host
  must not resolve to a private, loopback or reserved address (checked when saved and again before every call). No
  redirects are followed.
- Headers: `X-M3een-Event`, `X-M3een-Delivery`, `X-M3een-Timestamp`, and
  `X-M3een-Signature: sha256=HMAC_SHA256(secret, timestamp + "." + body)`. The secret is shown once after creation or
  rotation.
- Failed calls retry after 1, 5, 30, 120 and 720 minutes (`m3een:webhooks-retry`, every minute). An endpoint is switched
  off after 20 failures in a row; switching it back on resets the count.
- Emitting never breaks the action that caused it (it runs in a savepoint and errors are only reported).

## Production needs

- Scheduler: `m3een:messages-release` every 5 minutes and `m3een:webhooks-retry` every minute (both in
  `routes/console.php`), plus a queue worker.
- Twilio: an Egyptian alphanumeric sender id must be pre-registered by the academy (Twilio's Egypt guidelines say about 3
  weeks). Meta: the academy needs an approved template in each language it uses.

## Tests

| File                                                | What it proves                                                                                                                                                        |
| --------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Feature/Marketing/CouponTest.php`            | Percent and fixed coupons, free enrollment, limits under pending orders, dates, targets, used coupons locked, plan gate.                                              |
| `tests/Feature/Marketing/TrackingTest.php`          | Link click counts and is kept on the order, page views counted (not bots or staff), pixel ids validated and shown on public pages only.                               |
| `tests/Feature/Analytics/AnalyticsTest.php`         | Totals and sales, branch-limited staff, export needs the plan feature and is audited.                                                                                 |
| `tests/Feature/Messaging/MessagingTest.php`         | Phone normalising (Arabic digits too), Twilio connect (token never shown) and failure, opt-in, muted types, quiet-hours hold and release, signed callbacks, WhatsApp. |
| `tests/Feature/Integrations/WebhookTest.php`        | Secret shown once, signed delivery, event filter, plan gate and downgrade, unsafe addresses refused, retry, switch-off, ping and redelivery, teacher refused.         |
| `tests/Feature/Isolation/GrowthIsolationTest.php`   | RLS on the 7 new tables, 404 for another academy's ids, coupon codes and link slugs are per academy, composite keys, one academy's token cannot sign for another.     |
| `tests/Feature/Billing/ReadOnlyStudentWorkTest.php` | In a read-only academy a student starts, saves and submits an exam and completes a lesson; the owner still gets 423.                                                  |

444 tests pass (2026-12-14), with pint, PHPStan (level 7), `npm run check`, `npm run types:check` and the build.

## Not done or not verified

- **Twilio and Meta were tested only with faked HTTP responses.** No call was made to the real services. The Graph API
  version (`M3EEN_WHATSAPP_GRAPH_VERSION`, default `v23.0`) and Meta's status payload fields need a check against a real
  test number before launch.
- **Quiet hours do not know Egyptian public holidays**, only the 09:00 to 21:00 window and Friday/Saturday.
- **Messaging is not limited by plan yet**, because the academy pays its own provider. When M3een-provided credits are
  added, they will need a plan feature and a balance.
- **Webhook host checks happen before each call, but DNS can change between the check and the call** (DNS rebinding).
  Pinning the resolved address for the call is a phase 9 hardening item.
- **No inbound SMS or WhatsApp replies**, and no WhatsApp template management inside M3een (templates are made in Meta).
- **Analytics has no visitor de-duplication** (views, not unique visitors) and no funnel by link beyond orders.
- The new pages were checked for right-to-left layout in code (logical spacing only; addresses, secrets and phone
  numbers marked left-to-right) and by the Arabic translation test, not by a visual review in a browser.
