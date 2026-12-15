# Manual transfer payments (InstaPay, wallets, bank)

Phase 1, step 1 of the post-launch roadmap ("Egypt-market readiness"). Many Egyptian students pay by InstaPay or a
mobile wallet such as Vodafone Cash and send a screenshot of the receipt. This adds that flow to every academy, on the
academy's own accounts: the money never passes through M3een.

## How it works

1. **Academy setup.** In _Payments → Gateways_, the owner or accountant fills in _Transfer (InstaPay, wallet, bank)_: at
   least one of InstaPay address, wallet number or bank details, plus optional instructions, usual review time (minutes,
   default 30) and currency (default EGP). These values are shown to students, so none of them is a secret. The account
   has no test mode and no webhook.
2. **Student checkout.** The course or bundle page shows _Pay by transfer_. The order is created as `pending` with
   provider `manual`, and the student lands on the order page, which shows where to send the money, copy buttons, the
   order number to put in the transfer note, and an upload form (JPG, PNG, WebP or PDF, up to 8 MB, the method,
   sender number and a note). The page does not poll a gateway.
3. **Receipt submitted.** The receipt is stored as a tenant file (`files.purpose = payment_receipt`) and a
   `payment_receipts` row. The order's expiry moves to now + `M3EEN_MANUAL_REVIEW_DAYS` (default 14), so the reconcile
   job does not expire it while it waits. Every active member who holds `orders.manage` for that order's scope gets an
   `receipt_submitted` notification. Only one receipt can wait at a time.
4. **Review.** _Orders → Transfer receipts_ (`/manage/payments/receipts`) lists receipts by status, oldest first.
    - **Approve** records the payment with `PaymentRecorder::apply(..., confirmedBy: 'staff')`: one `charge`
      transaction (`receipt:<id>`), a ledger sale, enrolment, the `payment_received` notification, audit and the
      `order.paid` webhook, exactly as for a gateway. Approving twice is refused.
    - **Reject** needs a reason (3 to 500 characters). The student gets `receipt_rejected` with the reason and can upload
      a new receipt.
5. **Refunds.** A refund of a transfer order is recorded at once with reference `manual-refund:<refund id>`; the academy
   returns the money itself, outside M3een.

## Access and isolation

- Receipts are tenant rows with forced row-level security and composite tenant foreign keys, like orders.
- Students see and download only receipts on their own orders. Staff need `orders.view` on the order to open a
  receipt and `orders.manage` to approve or reject; anyone else gets 404. The queue itself needs staff access (403
  otherwise). Owners and accountants have `orders.manage`; academy admins and branch managers can view only.
- Files are served with `Cache-Control: private, no-store`, `nosniff` and a locked-down CSP; only images and PDF are
  accepted.
- There is no webhook route for `manual`: `/webhooks/payments/manual/...` returns 404.

## Schema

Migration `2026_12_15_002200_add_manual_transfer_payments`:

- `payment_gateway_accounts.provider` allows `manual`; `payment_transactions.confirmed_by` allows `staff`;
  `files.purpose` allows `payment_receipt`.
- New table `payment_receipts`: `order_id`, `file_id`, `method` (instapay, wallet, bank, other), `sender_reference`,
  `note`, `status` (submitted, approved, rejected), `submitted_by`, `reviewed_by`, `reviewed_at`, `rejection_reason`.
  Partial unique indexes allow one open and one approved receipt per order.

## Tests

`tests/Feature/Payments/ManualTransferTest.php` (10 tests): setup validation, checkout redirect and order page,
submit and notifications by permission, approval (one charge, ledger, enrolment, double approval refused, nightly
verify keeps it paid), reject and resubmit, access rules, upload validation, refund, cross-tenant isolation, queue
props.

## Not built

- Automatic matching against a bank or wallet statement (all approvals are by a person).
- A reminder when a receipt waits longer than the review time.
- Parents paying for a child: built in phase 1, step 3 ([parents.md](parents.md)); a parent's receipt goes through the same queue.
