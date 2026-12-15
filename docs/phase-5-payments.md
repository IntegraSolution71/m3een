# Phase 5: academy-owned payments

Stacked on phase 4 part 4 (`docs/phase-4-live-notifications.md`). Students pay the academy directly, through the
academy's own merchant account. M3een never holds the money, never sees card numbers, and takes no commission by
default. Bedaya's own subscription revenue (phase 6) will use separate tables and a separate ledger.

## Tables (all tenant tables: `tenant_id`, forced RLS, `tenant_isolation` policy, composite foreign keys)

| Table                           | Purpose                                                                                                                               |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `payment_gateway_accounts`      | One per academy and provider: test or live, encrypted credentials and webhook secret, status (pending, active, failed), enabled flag. |
| `orders`                        | A student's purchase: number, totals in minor units, currency, gateway account, gateway references, status, paid and refunded sums.   |
| `order_items`                   | The course or bundle bought, with its title and price at the time of purchase.                                                        |
| `payment_transactions`          | Each charge or refund the gateway confirmed, with how it was confirmed (webhook, server query, API answer). Unique per gateway ref.   |
| `refunds`                       | A refund request and its decision: requested, rejected, processing, succeeded, failed. At most one open refund per order.             |
| `payment_webhook_events`        | Every signed gateway event, stored once (unique per provider event id), with status, attempts and last error.                         |
| `payment_reconciliation_issues` | Something a person must look at: amount, currency or status mismatch, duplicate payment, payment after close, refund made elsewhere.  |
| `academy_ledger_entries`        | The academy's revenue ledger: sale, gateway fee, refund, commission, adjustment rows. Append-only.                                    |

Order statuses: `pending`, `paid`, `failed`, `cancelled`, `expired`, `refunded`, `partially_refunded`.

`enrollments.order_id` (added in phase 4) now has its composite key to `orders`, so an enrollment can only point at an
order of its own academy.

The ledger is append-only in the database, not just in the code: a trigger refuses `UPDATE`, `DELETE` and `TRUNCATE`,
and the app role only has `SELECT` and `INSERT`. A check constraint fixes the sign of each entry type (sales positive;
fees, refunds and commission negative). Each transaction gives at most one row per entry type. The ledger's
`tenant_id` key is `RESTRICT`, so an academy with financial history cannot be deleted by cascade.

Two SECURITY DEFINER functions owned by `m3een_resolver` return ids only:

- `m3een_payment_account_owner(id, provider)`: the academy of a gateway account, for the webhook.
- `m3een_payment_tenants_to_reconcile(pending_before, paid_after)`: academies with old pending orders, unprocessed
  webhook events, or (for the daily run) recently paid orders. The times come from the application.

## Who may do what (from the roles matrix)

- **Gateway accounts**: `settings.manage` (owner, academy admin). Saving or removing one asks for the password again.
  An account that already has orders is disabled, not deleted.
- **Buying**: any signed-in person on an academy's site. They join the academy as a student when they start a checkout.
- **Own orders**: a student sees their own orders, pays a pending one again, cancels it, and asks for a refund
  (`refunds.request`, scope `self`). A parent paying for a child is not built yet; a parent sees only orders they
  placed themselves.
- **Staff orders**: `orders.view` (academy admin, support staff academy-wide; branch manager for their branch) and
  `orders.manage` (owner, accountant).
- **Refunds**: `refunds.request` asks; `refunds.approve` (owner, accountant) approves, rejects, or refunds directly.
- **Reports and CSV export**: owner and accountant (`reports.financial`, `exports.financial`, or `orders.manage`
  academy-wide). Each export is written to the audit log.

## Flow

1. The student presses Buy on a course or bundle page. The order is checked (published, priced, prerequisites met,
   not already owned, currency supported by the chosen gateway). An open order for the same item is reused.
2. The order and its items are saved as `pending` with an expiry (48 hours by default), and the gateway is asked for a
   hosted checkout. The student is sent to the gateway's own page. If the gateway refuses, the order is kept as
   `failed` with the reason.
3. The order is paid **only** when the gateway confirms it to the server: a signed webhook, or a server-side query
   (when the student returns, when staff press "Check with gateway", or from the scheduled command). The return URL
   and anything the browser sends are never trusted. The return page polls the server, which asks the gateway.
4. On payment, inside one locked transaction: the amount and currency are compared with the order (a mismatch raises
   an issue and does not enroll); the charge transaction is stored (idempotent by gateway ref); the ledger rows are
   written; the student is enrolled in the course or every course of the bundle with source `order`; the student is
   notified.
5. A declined card keeps the order pending, so the student can try again. A final failure marks it `failed`.
6. A second payment for an already paid order is recorded and flagged (`duplicate_payment`), without a second
   enrollment. A payment that arrives after the order expired or was cancelled is honoured and flagged
   (`paid_after_close`).

Refunds go back through the same gateway account. A full refund (or a partial one with "remove access") ends the
enrollments from that order. The refund is complete only when the gateway confirms it, in its answer or by webhook;
only then are the refund transaction and the negative ledger row written. A refund made in the gateway's own dashboard
raises a `refund_mismatch` issue.

## Webhooks

`POST https://app.m3een.io/webhooks/payments/{provider}/{gateway account id}`. The id is mapped to its academy by the
resolver function. The signature is then checked with that account's own secret, inside that academy's scope. An
unknown id, a provider that does not match, and a bad signature all get the same 401, and nothing is stored. A valid
event is stored once (a repeat changes nothing) and applied at once. An event can only touch orders paid to the same
gateway account. Card numbers and personal details are removed from stored payloads.

## Gateways

Each gateway is an adapter behind one interface (`PaymentGateway`): credential fields, verify account, create
checkout, parse webhook, fetch payment, refund. Adding a provider means adding a class and a line in
`config/m3een.php`. What could and could not be checked against official documentation:

- **Paymob** (Egypt, first): Intention API and Unified Checkout. The webhook HMAC (SHA-512 over 20 fields of the
  transaction, in the `hmac` query parameter) and the checkout address `https://eg.checkout.paymob.com/?publicKey=…&
  clientSecret=…` are [Source: developers.paymob.com]. The intention endpoint (`/v1/intention/`), the auth token,
  transaction inquiry and refund endpoints, and the `is_refund` field are **[Memory, unverified]**.
- **Fawry** (Egypt, first): Express Checkout, payment status v2, refund, and the V2 server notification signature. All
  of it is **[Memory, unverified]**: Fawry's developer portal could not be read from here.
- **Stripe**: Checkout Sessions. The webhook signature (`t=` and `v1=`, HMAC-SHA256 of `{t}.{body}`, 5-minute
  tolerance) is [Source: docs.stripe.com]. Endpoint field names are [Memory]. Credentials are checked with
  `/v1/balance`, which also confirms test or live mode.
- **PayPal**: Orders v2; an approved order is captured by the server, never by the browser. The webhook is checked
  with PayPal's verify-webhook-signature API; the header list is [Source: developer.paypal.com blog], the rest is
  [Memory, unverified]. Only USD, EUR and GBP are offered.

Every unverified detail is also marked in the adapter's code. **Each adapter must be run against the provider's
sandbox before any live use.** The tests use faked HTTP answers only; no real gateway was called.

## Reconciliation

`php artisan m3een:payments-reconcile` (scheduled every 10 minutes) retries failed webhook events (up to 8 attempts),
asks the gateway about pending orders older than 10 minutes, and expires unpaid orders. With `--verify-paid` (daily at
03:30) it also asks the gateway about orders paid in the last two days and flags any the gateway no longer reports as
paid, or reports with another amount. Issues are shown to staff on the order and in reports; a person closes them with
a note.

## Commission

There is no mandatory commission. `CommissionPolicy` is bound in the container; the default `NoCommission` returns 0.
A negotiated commission can be configured later through `m3een.payments.commission_policy`. Any amount is only
recorded (order field and a negative ledger row). M3een does not collect it.

## Deviations from the architecture doc

- Webhooks are applied inline in the request, not on a queue. The event is stored first; if applying it fails, it is
  marked `failed`, and the scheduled command retries it. This keeps payments working without a queue worker.
- Coupons and discounts: `discount_minor` exists, but there are no coupon screens yet (P8 marketing).
- Manual transfer payments (InstaPay, wallets, bank) were added later: see [manual-transfers.md](manual-transfers.md).
- Parents buying for a child, and seeing a child's orders, are not built yet.

## Before production

- Queue worker and scheduler running (the reconcile command depends on the scheduler).
- Each gateway tested end to end in its sandbox: checkout, webhook, refund, and the field names marked unverified.
- `APP_URL` set to `https://app.m3een.io`, because the webhook and return addresses are built from it.
- Academy owners need clear setup guides: for Paymob, the HMAC secret and the callback URL shown on the gateway screen;
  for Stripe, the webhook signing secret.

## Tests

- `tests/Feature/Payments/CheckoutTest.php`: buying, webhook and query confirmation, idempotency, mismatches, declined
  cards, bundles, refused purchases, own orders only.
- `tests/Feature/Payments/GatewayAccountTest.php`: connecting, verifying, encryption, disabling.
- `tests/Feature/Payments/OtherGatewaysTest.php`: Fawry, Stripe and PayPal signatures and flows.
- `tests/Feature/Payments/RefundTest.php`: full, partial, request and approve, reject, roles, webhook-confirmed,
  refused by gateway, refund made elsewhere.
- `tests/Feature/Payments/ReconcileAndReportTest.php`: missed webhook, expiry, retry, `--verify-paid`, append-only
  ledger, report totals, safe CSV export, report permissions.
- `tests/Feature/Isolation/PaymentIsolationTest.php`: forced RLS on all eight tables, rows hidden across academies,
  composite keys refuse every cross-academy reference, every new address answers 404 for another academy's ids, one
  academy's gateway cannot confirm or refund another's orders, and the reconcile command stays inside each academy.
