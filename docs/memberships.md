# Monthly memberships

Phase 2, step 4 (roadmap #10).

## How it works

- A membership is a bundle with **Sell as a monthly membership** turned on
  (Manage, Bundles, edit). It needs a price and an access period in days
  (30 for a monthly membership). The bundle can hold any of the academy's
  courses, for example one grade's subjects for the month.
- The student buys it like any bundle, by card, wallet transfer (receipt
  review) or any gateway the academy accepts. Parents can pay for a linked
  child the same way.
- Each payment adds one period. A student can pay for the next period in the
  last days of the current one (the last week for a monthly membership, a
  quarter of the period for shorter ones); the new period starts when the
  current one ends, so paying early loses nothing. Paying further ahead is
  refused. After a membership lapses, the next payment starts from the day
  it is made.
- Three days before the end, the student gets a reminder (in-app and e-mail)
  that links to the membership page, where a **Renew now** button pays for
  the next period. One reminder per period.
- The membership page shows "per month" (or "every N days") and, for a
  member, the date the membership is paid until.
- On the staff side, the bundle's student list shows each member's end date.
- Courses a student already had on their own keep their own terms; the
  membership only extends the enrollments it opened.

## Refunds

Refunding a membership order with "end access" takes back the period that
order paid for (the end date moves back by one period), not the whole
membership, because earlier periods were paid by other orders.

## Not included

- No automatic card charge: each period is a normal order the student pays.
  Saving cards (gateway tokenisation) is a separate decision.
- Live classes are not part of a membership yet: it unlocks courses.
- Pro-rating or pausing a membership.

## Data and jobs

| Change                                   | Purpose                                          |
| ---------------------------------------- | ------------------------------------------------ |
| `bundles.renews`                         | the bundle is a membership (needs `access_days`) |
| `enrollments.renewal_reminded_at`        | reminder sent for the current period             |
| `m3een_memberships_due_for_reminder(at)` | ids of memberships ending within 3 days          |
| `m3een:membership-reminders`             | scheduler, daily at 09:00 (server time)          |

## Tests

`tests/Feature/Payments/MembershipTest.php` (renewal dates, early and lapsed
renewal, refusal of paying far ahead, refund of one period, reminders, staff
validation).
