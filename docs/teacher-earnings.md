# Teacher earnings share

Phase 2, step 9 (roadmap #15).

Academies often pay teachers a percentage of their course sales. M3een
now keeps that percentage and reports what each teacher has earned. It is
a report: students pay the academy's own gateway and the academy pays its
teachers itself. M3een moves no money.

## Setting shares

**Teacher earnings** (`/manage/teacher-earnings`) is for people who see the
payment reports (`reports.financial` or `orders.manage` on the whole
academy: owner, academy admin, accountant by default).

- The **Teacher shares** list has one row per teacher on each course (from
  the course's teachers). Enter a percentage (up to two decimals) or leave
  it empty for no share.
- The teachers of one course cannot share more than 100%.

## The report

For a period (this month by default), per teacher and course: courses
sold, **net sales** and **earned**, per currency, plus a CSV download for
people allowed to export financial data.

How net sales are counted for each course sold:

1. Take the order's paid amount less its refunds (so coupons and refunds
   lower it).
2. Split it across the order's lines by their price.
3. Gateway fees are not taken off.
4. The order counts in the period it was paid (refunds made later still
   lower it when the report is run again).

Earned = net sales × share, rounded down to the smallest currency unit for
each order line. Bundles and memberships are not split between teachers;
only courses bought on their own count.

Example: a 200 EGP course bought with a 50 EGP coupon gives 150 EGP net. In
a 300 EGP order (200 + 100 courses) with 60 EGP refunded, the 200 EGP
course's net is 240 × 200 / 300 = 160 EGP. With a 30% share the teacher
earned (150 + 160) × 30% = 93 EGP.

## Teachers

A teacher with a share on any course gets **My earnings** (`/my-earnings`)
in the menu: their totals, a line per course and their shares.

## Data

`course_instructors.revenue_share_percent` (numeric 5,2, empty or more than
0 and at most 100).

## Tests

`tests/Feature/Payments/TeacherEarningsTest.php` (the example above,
period, unpaid orders, CSV, the teacher's own page, permissions, the 100%
limit, another academy).
