# Parents: linking with a code and paying for a child

Phase 1, step 3 of the post-launch roadmap ("Egypt-market readiness"). Until now only staff could link a parent to a
student (by e-mail, on the student's page). Now families can do it themselves, and a parent can pay for a child.

## Linking with a code

1. The student opens **Family** (`/family`) and makes a code: 8 characters from an alphabet without look-alike
   characters (no 0/O, 1/I/L), one use, valid 7 days. It is shown once; only its SHA-256 hash is stored in
   `guardian_invites`. Making a new code stops the previous unused one.
2. The parent signs up on the academy site (they join as a member, like everyone who signs up there), opens **Family**,
   and enters the code with an optional relationship (mother, father, guardian, other). Spaces, dashes and lower case are
   accepted.
3. The parent gains the `parent` role in that academy and a **verified** guardian link: giving the code is the
   student's consent. The student gets a `parent_linked` notification naming the parent, so a leaked code is noticed.
4. The student sees linked parents on the same page and can remove any of them; the parent then loses access to the
   child's record at once.

Limits: making codes is throttled to 10 per 10 minutes, entering codes to 5 per 10 minutes per user. Codes only work in
the academy where they were made (row-level security). A student cannot use their own code. Staff linking by e-mail is
unchanged.

## Paying for a child

- On a priced course or bundle page, a parent with verified children sees **Who is this for?** (Myself, or a child).
- The order is the child's (`student_membership_id`), and the parent is recorded as `orders.payer_membership_id`. The
  enrollment, progress and certificate are the child's.
- The parent sees the order in **My orders** ("For <child>") and on its page, can pay again, cancel, and upload a
  transfer receipt. The child sees the same order in their list.
- `payment_received` and `receipt_rejected` notifications go to both the child and the parent.
- Only a verified link counts; buying "for" anyone else returns 403. A pending order is reused only for the same student
  and the same payer.
- Refund requests stay with the student: the parent role's `refunds.request` is scoped to `self`, which means the
  order's student. The academy can still refund from the order.

## Schema

Migration `2026_12_15_020000_add_parent_codes_and_order_payer`: `guardian_invites` (`student_membership_id`,
`code_hash`, `expires_at`, `used_at`, `used_by`; row-level security, tenant foreign keys, unique hash per academy) and
`orders.payer_membership_id` (nullable, tenant foreign key, `SET NULL`).

## Tests

`tests/Feature/People/ParentLinkingTest.php` (7 tests): code shown once and hashed, linking and role, one use, bad,
replaced, expired and own codes, student removal, cross-academy codes, parent paying by transfer for a child who is then
enrolled (with notifications to both), and buying for a child who is not linked.

## Not built

- A parent paying for several children in one order.
- Parent refund requests.
- Parents linking through a WhatsApp or SMS message from the academy.
