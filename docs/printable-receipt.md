# Printable payment receipt

Phase 2, step 11. Every paid order now has a receipt that can be printed or saved as a PDF from the browser, the
same way certificates work. M3een does not make PDFs on the server.

## Who sees it

- **The student**, and **the parent who paid** for the student, see a **Receipt** button on the order page
  (`/orders/{order}`). It opens `/orders/{order}/print`.
- **Staff** who can view the order see the same button on **Manage → Orders → order**
  (`/manage/orders/{order}/print`). Branch-scoped staff only see orders in their branch, as before.
- An order that never took money (pending, failed, cancelled) has no receipt. Its print address returns 404.

## What it shows

- **The academy:** its name and logo, plus the contact address, phone and email from **Manage → Branding →
  Contact details**, and its address on M3een.
- **The order:** receipt number (the order number), paid date, and the student's name and email. When a parent paid,
  it also shows "Paid by" with the parent's name.
- **Lines:** item, quantity and amount. Then the subtotal, any discount and the total paid. Each completed refund is
  listed with its date, followed by the net paid.
- **Payment:** the gateway (Paymob, Fawry, Stripe, PayPal or transfer), the card or wallet type when the gateway
  reported it, and the payment reference.
- A line saying it is a **payment receipt, not a tax invoice**. Egyptian e-invoices (ETA) are not covered: the
  academy issues those from its own tax system.

## Code

- `App\Modules\Payments\Services\OrderReceipt` builds the data. `available()` is true when `paid_at` is set and
  `paid_minor > 0`.
- The print actions are `MyOrdersController::printable` and `ManageOrderController::printable`. They use the same
  access checks as the order pages.
- `resources/js/pages/receipt.tsx` is a page with no app layout, and its toolbar is hidden when printing.
- Tests: `tests/Feature/Payments/OrderReceiptTest.php`.
