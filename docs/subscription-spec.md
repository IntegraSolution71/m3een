# Subscription management specification

Deliverable 8. How Bedaya charges academies for M3een, as built in `main`. Full notes and tests: `docs/phase-6-billing.md`;
staff screens: `docs/manuals/en/admin-manual.md`.

## Catalogue (platform tables, edited by staff at `admin.m3een.io/billing/plans`)

| Table                    | Content                                                                                                  |
| ------------------------ | -------------------------------------------------------------------------------------------------------- |
| `plans`                  | Code, Arabic/English name, academy type (or all), public/hidden, trial flag (exactly one), by agreement  |
| `plan_prices`            | Plan × currency × interval (month, year), minor units, can be switched off                               |
| `plan_entitlements`      | One value per plan and key; `null` = unlimited; features 0 or 1                                          |
| `addons`, `addon_prices` | Extra units of one entitlement, plans they are sold on, max units                                        |
| `billing_settings`       | Trial days, grace days, read-only days, renewal notice days, invoice due days, warning percent, currency |

Seeded draft, **not approved**: Trial 14 days; Basic 699 EGP/month; Professional 1,799; Business 4,999; Enterprise by
agreement; a year costs 10 months. A change applies to the next invoice; issued invoices never change.

## Entitlement keys (`config/m3een/entitlements.php`)

| Key                         | Enforced at                                                               |
| --------------------------- | ------------------------------------------------------------------------- |
| `max_active_students`       | Manual enrollment and the start of checkout (a paid order always enrolls) |
| `max_published_courses`     | Publishing a course                                                       |
| `max_teachers`, `max_staff` | Giving a teacher or other staff role (custom roles count as staff)        |
| `storage_gb`                | Every upload through `TenantFileStore`                                    |
| `bandwidth_gb`              | Shown only; **not metered yet**                                           |
| `live_sessions_per_month`   | Scheduling a live session                                                 |
| `custom_domains`            | Adding a custom domain                                                    |
| `advanced_reports`          | CSV exports                                                               |
| `marketing_tools`           | Creating coupons and links; loading pixels                                |
| `api_access`                | Creating API tokens; outgoing webhooks                                    |
| `hide_powered_by`           | Branding footer checkbox                                                  |
| `ai_features`               | AI features (academy must also turn them on)                              |
| `ai_credits_per_month`      | AI credits a month (1 credit = US$0.01); add-on `ai_credits_1000`         |

Effective value = plan + add-ons + overrides in force (`Entitlements`, cached per request). A limit blocks only the next
addition; nothing existing is removed. Web answers with a toast; JSON answers 403 with `entitlement` and `limit`.

## Lifecycle

```
new academy ─▶ trialing ─(trial ends unpaid)─▶ read_only ─(read_only_days)─▶ suspended
trialing / read_only / suspended / cancelled ─(plan paid)─▶ active
active ─(period ends, renewal unpaid)─▶ past_due (grace_days) ─▶ read_only
active ─(cancelled)─▶ active until period end ─▶ cancelled
staff lock ─▶ suspended (clock does not move it); unlock ─▶ state from the dates
```

| State                      | Effect                                                                                                                       |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| trialing, active, past_due | Full use                                                                                                                     |
| read_only                  | Pages open; writes refused with 423, except student work (exams, answer files, lesson completion, own notification settings) |
| suspended, cancelled       | Notice page; owner keeps billing and support pages                                                                           |

**No state and no code path deletes academy data.** `m3een:billing-run` (hourly) advances each due academy inside its own
scope and queries the gateway for open invoices.

## Plan changes (owner, `subscription.manage`)

- Upgrade: new invoice; credit for the unused part of the current period, per second; new period starts when paid.
- Downgrade, or year → month: scheduled for the period end; open renewal invoice reissued at the lower price; choosing
  the current plan again cancels the change.
- Add-ons: adding bills the rest of the period now; removing waits for renewal.
- Cancel (password again): active runs to period end; otherwise stops now. Resume undoes a pending cancellation.
- Enterprise and locked subscriptions cannot be changed by the owner.

## Invoices and payments

- Number `M3-YYYY-######`; purposes plan, renewal, add-ons, services; renewal invoice issued `renewal_notice_days` before
  the period end, once per period.
- Online: Bedaya's own merchant account (`M3EEN_BILLING_PROVIDER`, default Paymob; `M3EEN_BILLING_MODE`,
  `M3EEN_BILLING_CREDENTIALS`, `M3EEN_BILLING_WEBHOOK_SECRET`), webhook `https://app.m3een.io/webhooks/billing/{provider}`.
  Paid only after the gateway confirms to the server.
- Offline: staff with `platform.billing.manage` record bank or cash payments (reference unique per academy).
- Underpay, overpay, double pay and pay-after-void are flagged for review, never silently accepted or dropped.
- Refunds are negative ledger rows recorded by staff, never more than paid.
- `platform_ledger_entries` and `saas_payments` are append-only.

## Manual and enterprise terms (Super Admin)

Subscription kind self-serve, manual or enterprise; negotiated price; per-key overrides with reason, approver and optional
expiry; trial and period changes; lock and unlock. All written to the audit log.

## Not built or not verified

Bedaya's gateway not sandbox-tested; no card-on-file auto-renewal; no invoice PDF, VAT lines or multi-currency pricing;
bandwidth not metered from Bunny; finance-proposed overrides have no approval flow; online payment of M3een invoices is
not configured on staging.
