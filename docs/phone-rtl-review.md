# Phone and Arabic layout review

Step 5 of the post-launch "Egypt-market readiness" phase. Date: 2026-12-15.

## What was checked

A local copy with a seeded Arabic academy (grades, a device limit, four
courses, a student, a parent linked to the student, a manual transfer
gateway) was opened in Chromium in Arabic at 375 px and 320 px wide. These
pages were checked as a visitor, a student, a parent and the owner:

- Visitor: academy home, course list, course page, sign-in, sign-up (with the
  grade question).
- Student: dashboard, course list, Family, My learning, a lesson, My orders,
  an order waiting for a transfer (including uploading a receipt).
- Parent: dashboard, Family, My children, a course page (buying for a child),
  My orders.
- Owner: students (device limit, grades), courses, a course editor, orders,
  transfer receipts, payment gateways.
- The academy site menu and the app side menu, opened.

Every page was right-to-left, and no page was wider than the screen at either
width. Wide management tables scroll sideways inside their own box.

## Fixed

| Issue                                                                                                                                                                   | Fix                                                                                           |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| The payment method showed "Transfer (InstaPay, wallet, bank)" in English on the order page, the orders table, the order details, payment reports and the gateways page. | Gateway names now go through the translation (brand names such as Paymob stay as they are).   |
| The receipt upload showed the browser's own "Choose File / No file chosen", in the phone's language, not the page's.                                                    | A small file picker (`components/file-picker.tsx`) with Arabic text and the chosen file name. |
| "Member since" on the dashboard showed the raw date `2026-12-15`, which right-to-left text displayed as `15-12-2026`.                                                   | The date is formatted for the page language, like other dates.                                |

## Guard

`tests/Feature/TranslationCoverageTest.php` reads every `t('…')` string in
`resources/js` and fails if `lang/ar.json` has no Arabic for it.

## Not changed

- Numbers: prices and dates use Arabic-Indic digits (the `ar-EG` format),
  while counts and percentages use Latin digits. Both are common in Egypt; a
  single choice can be made later as a setting.
- Owner tables are not turned into cards on phones; they scroll sideways.
  Owners mostly manage from a computer.
