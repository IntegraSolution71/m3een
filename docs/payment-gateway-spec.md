# Payment gateway integration specification

Deliverable 7. How students pay academies, as built in `main`. The full design notes, tables and tests are in
`docs/phase-5-payments.md`; coupons in `docs/phase-8-growth.md`; sandbox procedures in `docs/sandbox-runs.md`.

## Rules

1. Students pay the **academy's own merchant account**. M3een never holds the money and takes no commission by default
   (`NoCommission`; a negotiated `CommissionPolicy` can be bound later, and is only recorded, never collected).
2. M3een **never sees card numbers**: checkout happens on the gateway's hosted page.
3. An order is paid **only** when the gateway confirms it to the server (signed webhook or server-side query). The
   browser's return is never trusted.
4. Academy revenue (`academy_ledger_entries`) and Bedaya revenue (`platform_ledger_entries`) never share a table,
   gateway account or webhook address.

## Adapter interface

`PaymentGateway` (one class per provider, registered in `config/m3een.php`): credential fields, verify account, create
checkout, parse webhook, fetch payment, refund. Adding a provider is a new class and a config line.

| Provider       | API used                                                | Webhook check                                                  | Verified against official docs                                                              |
| -------------- | ------------------------------------------------------- | -------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| Paymob (Egypt) | Intention API, Unified Checkout                         | HMAC-SHA512 over the transaction fields (`hmac` parameter)     | HMAC and checkout URL: yes. Intention, auth, inquiry and refund endpoints: **not verified** |
| Fawry (Egypt)  | Express Checkout, payment status v2, refund             | V2 server notification signature; empty secure key refused     | **Not verified** (portal not readable)                                                      |
| Stripe         | Checkout Sessions; `/v1/balance` to check keys and mode | `Stripe-Signature` `t=`/`v1=`, HMAC-SHA256, 5-minute tolerance | Signature: yes. Field names: from memory                                                    |
| PayPal         | Orders v2, server-side capture                          | verify-webhook-signature API                                   | Headers: yes; rest from memory. USD, EUR, GBP only                                          |

Every unverified detail is marked in the adapter code. **No adapter has been run against a provider sandbox yet.**

## Gateway accounts

`payment_gateway_accounts`: one per academy and provider, `test` or `live`, credentials and webhook secret encrypted
(`encrypted` casts), status `pending` / `active` / `failed`, enabled flag. Managed by the owner (`gateways.manage`),
saving or removing asks for the password again. An account with orders is disabled, never deleted. Secrets are never
sent to the browser.

## Order lifecycle

```
pending ──(gateway confirms amount and currency)──▶ paid ──▶ partially_refunded / refunded
pending ──(declined)──▶ pending (retry)    pending ──(final failure)──▶ failed
pending ──(48 h, or student cancels)──▶ expired / cancelled
```

1. Buy: checks published, priced, prerequisites, not already owned, currency supported, coupon valid (row lock, pending
   orders count towards `max_uses`). An open order for the same item is reused.
2. The order is saved `pending` with an expiry, and the gateway is asked for a hosted checkout.
3. Payment, in one locked transaction: amount and currency compared (mismatch → issue, no enrollment); transaction
   stored, unique per gateway reference; ledger rows written; enrollment (source `order`) in the course or every course
   of the bundle; student notified; `order.paid` webhook emitted.
4. A 100% coupon enrolls at once (source `coupon`) without a gateway.

## Webhooks

`POST https://app.m3een.io/webhooks/payments/{provider}/{gateway account id}`. The id is mapped to its academy by
`m3een_payment_account_owner`; the signature is checked with that account's secret inside that academy's scope. Unknown
id, wrong provider and bad signature all get the same 401 and nothing is stored. Valid events are stored once (unique
per provider event id), applied at once, and retried by the scheduler if applying fails (up to 8 attempts). Card numbers
and personal details are stripped from stored payloads. An event can only touch orders of the same gateway account.

## Duplicates and mismatches

| Case                                                 | Handling                                                       |
| ---------------------------------------------------- | -------------------------------------------------------------- |
| Same webhook twice                                   | Stored once; second delivery changes nothing                   |
| Second payment for a paid order                      | Recorded and flagged `duplicate_payment`; no second enrollment |
| Payment after the order expired or was cancelled     | Honoured and flagged `paid_after_close`                        |
| Amount or currency differs                           | Flagged; no enrollment                                         |
| Refund made in the gateway dashboard                 | Flagged `refund_mismatch`                                      |
| Gateway no longer reports a paid order (daily check) | Flagged                                                        |

Issues are shown on the order and in reports; a person closes each with a note.

## Refunds

Requested by the student (`refunds.request`, scope self) or started by staff; approved by the owner or accountant
(`refunds.approve`); at most one open refund per order. The refund goes through the same gateway account and is complete
only when the gateway confirms it; then the refund transaction and a negative ledger row are written. A full refund (or a
partial one with "remove access") ends the enrollments from that order.

## Reconciliation and reports

`m3een:payments-reconcile` every 10 minutes (retry events, query pending orders older than 10 minutes, expire orders) and
`--verify-paid` daily at 03:30. Reports and CSV export (`reports.financial`, `exports.financial`; CSV also needs the
plan's `advanced_reports`), each export audited. The ledger is append-only in the database.

## Manual transfers (provider `manual`)

Built in phase 1 of the post-launch roadmap; details in [manual-transfers.md](manual-transfers.md). The academy lists
its InstaPay address, wallet number or bank details; the student uploads a receipt; staff with `orders.manage` approve
it, which records the payment through the same `PaymentRecorder` as the gateways (`confirmed_by = staff`).

## Not built

Card-on-file, gateway settlement-file reconciliation. (Parents paying for a child: see [parents.md](parents.md).)
