# Phase 6: M3een subscriptions and billing

Stacked on phase 5 (`docs/phase-5-payments.md`). This is how Bedaya charges academies for M3een. It is separate from
phase 5, where students pay academies. Bedaya's fees go through Bedaya's own merchant account into Bedaya's own ledger
(`platform_ledger_entries`). Academy revenue stays in `academy_ledger_entries`. The two never share a table, a gateway
account or a webhook address.

## Catalogue (no `tenant_id`; edited by M3een staff, never in code)

| Table               | Purpose                                                                                                               |
| ------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `plans`             | Code, Arabic/English name, academy type it is for (or all), public or hidden, trial flag (exactly one), by agreement. |
| `plan_prices`       | Price per plan, currency and interval (month, year), in minor units. A price can be switched off.                     |
| `plan_entitlements` | One value per plan and key. `null` means unlimited; features are 0 or 1.                                              |
| `addons`            | Extra units of one entitlement (for example +100 GB), the plans they are sold on, and the most units per academy.     |
| `addon_prices`      | Add-on price per currency and interval.                                                                               |
| `billing_settings`  | Trial days, grace days, read-only days, renewal notice days, invoice due days, limit warning percent, currency.       |

The entitlement keys are listed in `config/m3een/entitlements.php`: active students, published courses, teachers, other
staff seats, storage (GB), streaming bandwidth (GB per month), live sessions per month, custom domains, advanced
reports, marketing tools, API access, and hiding "Powered by M3een".

The migration seeds the draft catalogue from the pricing draft. **These prices are drafts and not approved.** Trial: 14
days. Basic: 699 EGP a month. Professional: 1,799 EGP. Business: 4,999 EGP. Enterprise: by agreement. A year costs 10
months. The draft limits are in the migration. Staff change all of these at `admin.m3een.io/billing/plans`. A change
applies to the next invoice. An invoice already issued never changes.

## Tenant tables (`tenant_id`, forced RLS, `tenant_isolation` policy, composite foreign keys)

| Table                          | Purpose                                                                                                              |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------------- |
| `subscriptions`                | One per academy: plan, status, kind (self-serve, manual, enterprise), interval, period dates, negotiated price.      |
| `subscription_addons`          | Add-on units held, and units scheduled for the next period.                                                          |
| `tenant_entitlement_overrides` | A negotiated value for one key, with reason, approving staff member and optional expiry.                             |
| `usage_counters`               | Metered usage per month (streaming bytes, video storage bytes).                                                      |
| `subscription_events`          | Every lifecycle change, with who made it.                                                                            |
| `saas_invoices`                | Number `M3-YYYY-######`, purpose (plan, renewal, add-ons, services), subtotal, credit, total, status, review flag.   |
| `saas_invoice_lines`           | Plan, add-on or service lines.                                                                                       |
| `saas_payments`                | A gateway payment (webhook or server query) or a bank or cash payment recorded by staff. It cannot be updated.       |
| `saas_webhook_events`          | Every signed event from Bedaya's gateway, stored once per provider event id.                                         |
| `platform_ledger_entries`      | Bedaya's ledger: charge, refund, adjustment rows by revenue type (subscription, add-on, service). It is append-only. |

The ledger is append-only in the database: a trigger refuses `UPDATE`, `DELETE` and `TRUNCATE`, and the app role has
`SELECT` and `INSERT` only. Payments cannot be updated or deleted. Invoices, lines, subscriptions and events cannot be
deleted.

A bank or cash reference must be unique within one academy, so two academies can each have a receipt "R-1". A gateway
transaction reference must be unique across the platform.

SECURITY DEFINER functions owned by `m3een_resolver` return ids or totals only. They never return academy content:

- `m3een_saas_invoice_owner(number, provider, gateway_ref)`: finds the academy that owns an invoice, for the webhook.
- `m3een_billing_tenants_due(now, until)`: academies with something due, for the hourly run.
- `m3een_platform_billing_directory()`: each academy's commercial state, for the staff list.
- `m3een_platform_revenue(from, to)`: ledger totals by month, currency and type.

Staff actions on one academy run inside that academy's own scope (`DatabaseScope`), so RLS still applies to them.

## Lifecycle

```
new academy ─▶ trialing ─(trial ends unpaid)─▶ read_only ─(read_only_days)─▶ suspended
trialing / read_only / suspended / cancelled ─(plan paid)─▶ active
active ─(period ends, renewal unpaid)─▶ past_due (grace_days) ─▶ read_only
active ─(cancelled)─▶ stays active until the period end ─▶ cancelled
staff lock ─▶ suspended (not moved by the clock); unlock ─▶ whatever the dates say
```

- `tenants.status` follows every change. Only `trial`, `active` and `past_due` are usable.
- **Read-only**: every page opens, but every change is refused with 423. **Suspended and cancelled**: a notice page.
- In every state, the owner can still sign in and use the billing pages (`/manage/billing`), so they can always pay.
- **Nothing is ever deleted.** No state removes or hides academy data, and no code path deletes data when a
  subscription expires.
- The renewal invoice is issued `renewal_notice_days` before the period ends, once per period. Paying it continues the
  period from the old end date.
- `php artisan m3een:billing-run` runs hourly (`routes/console.php`). It advances each due academy inside that
  academy's own scope, and asks the gateway about open invoices whose webhook did not arrive.

## Plan changes (owner only, `subscription.manage`)

- **Upgrade** (a higher monthly cost, or the same plan on a longer interval): a new invoice. The credit is the unused
  part of the current period, calculated per second. The new period starts when the invoice is paid.
- **Downgrade**, or **year to month**: scheduled for the end of the paid period. Any open renewal invoice is reissued
  at the lower price. Choosing the current plan again cancels the scheduled change.
- **Add-ons**: adding units bills the rest of the period now. Removing units waits for the renewal. An add-on is sold
  only on the plans it lists, up to its maximum.
- **Cancel** asks for the password again. An active subscription runs to the end of its period. In any other state it
  stops now. **Resume** undoes a cancellation that is still waiting for the period end.
- Enterprise and locked subscriptions cannot be changed by the owner.

## Limits

`Entitlements` adds the plan values, the add-ons and any overrides that are in force, and caches the result per
request. A limit blocks only the next addition. Nothing that already exists is removed. Where each limit is checked:

| Key                        | Where                                                                          |
| -------------------------- | ------------------------------------------------------------------------------ |
| `max_active_students`      | Manual enrollment, and the start of checkout. **A paid order always enrolls.** |
| `max_published_courses`    | Publishing a course.                                                           |
| `max_teachers`/`max_staff` | Giving someone a teacher or staff role (API and web).                          |
| `storage_gb`               | Any upload through `TenantFileStore` (size of the upload counted).             |
| `live_sessions_per_month`  | Scheduling a live session.                                                     |
| `custom_domains`           | Adding a custom domain.                                                        |
| `advanced_reports`         | Payment report CSV export.                                                     |
| `api_access`               | Creating an API token.                                                         |
| `hide_powered_by`          | The branding checkbox (the footer is forced on without it).                    |

A web request answers with a toast and an error under `billing`. A JSON request answers 403 with `entitlement` and
`limit`. The plan page shows usage against each limit and warns at `limit_warning_percent`.

## Payments to Bedaya

- **Online**: Bedaya's merchant account is configured with `M3EEN_BILLING_PROVIDER` (default `paymob`),
  `M3EEN_BILLING_MODE`, `M3EEN_BILLING_CREDENTIALS` (JSON, the same keys as an academy's account) and
  `M3EEN_BILLING_WEBHOOK_SECRET`. Billing reuses the phase 5 adapters, but with an account built in memory and an
  order that is never saved. Nothing is written to the academy payment tables. Webhook:
  `https://app.m3een.io/webhooks/billing/{provider}`.
- An invoice is paid only after the gateway confirms it to the server, by a signed webhook or a server-side query. The
  return page in the browser only triggers that query. A repeated event changes nothing.
- **Bank transfer or cash**: staff record it with `platform.billing.manage`. Instructions shown on the invoice come from
  `M3EEN_BILLING_BANK_INSTRUCTIONS`.
- Underpayments, overpayments, paying twice and paying after a void are flagged on the invoice for staff to review.
  They are never accepted or dropped silently.
- **Refunds** are negative ledger rows recorded by staff. They cannot exceed what was paid. The money itself moves in
  the gateway dashboard or by transfer.

## Staff (admin.m3een.io)

| Page                                  | Permission                                                               |
| ------------------------------------- | ------------------------------------------------------------------------ |
| Plans, add-ons, billing rules         | view: `platform.plans.view`; edit: `platform.plans.manage` (Super Admin) |
| Academy subscriptions (list, one)     | `platform.billing.view`/`manage` or `platform.overrides.manage`          |
| Terms, negotiated limits, trial, lock | `platform.overrides.manage` (Super Admin)                                |
| Invoices, payments, voids, refunds    | `platform.billing.manage` (Finance)                                      |
| M3een revenue                         | `platform.billing.view`/`manage`                                         |

Every change to the catalogue, a subscription or an override is written to the audit log.

## Tests

| File                                                  | What it proves                                                                                                                               |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Feature/Billing/SubscriptionLifecycleTest.php` | Trial, activation, yearly, trial → read-only → suspended with data kept, reactivation, renewal, grace, cancellation, permissions.            |
| `tests/Feature/Billing/PlanChangeTest.php`            | Upgrade credit, scheduled downgrade, withdrawing it, month ↔ year, add-ons up and down, refused add-ons.                                     |
| `tests/Feature/Billing/PlanLimitsTest.php`            | Every enforced limit and feature, paid orders always enroll, unlimited values, overrides and expiry, JSON answer.                            |
| `tests/Feature/Billing/BillingPaymentsTest.php`       | Bedaya's account (not the academy's), signed and idempotent webhooks, return page, hourly pickup, review flags, append-only ledger, refunds. |
| `tests/Feature/Billing/AdminBillingTest.php`          | Staff permissions, price and limit editing, settings, enterprise contract, service invoices, void, revenue, trial, lock.                     |
| `tests/Feature/Isolation/BillingIsolationTest.php`    | RLS on all 10 tenant tables, cross-academy writes, composite keys, 404s on every billing address, usage, webhooks, the hourly run.           |

## Not done or not verified

- **Bedaya's gateway has not been tested against a real sandbox.** The Paymob flow is tested only with `Http::fake`
  (the same adapter as phase 5, which also needs a sandbox run). Fawry, Stripe and PayPal billing use the same adapters
  and are untested for billing.
- **No card-on-file automatic charging.** Renewals are invoices that the owner pays, or that staff mark as paid.
- **Streaming bandwidth is not metered yet.** `usage_counters` and `UsageMeter::record()` exist, but nothing reads
  Bunny's statistics into them. Video storage counts only what is recorded there. The bandwidth limit is shown but
  never reached.
- **`marketing_tools` is a flag only.** There are no marketing tools yet (phase 8).
- **API access is checked only when a token is created.** Tokens created before a downgrade keep working until they
  expire (90 days).
- **Read-only refuses every change**, including a student submitting an exam or marking a lesson complete. Whether
  students should keep learning during read-only is a product decision to confirm.
- No invoice PDF, tax (VAT) lines, multi-currency pricing or coupons. The invoice page is printable from the browser.
- The prices, limits, trial length and grace periods are the unapproved draft. They need Bedaya's decision.
