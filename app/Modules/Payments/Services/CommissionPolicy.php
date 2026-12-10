<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Models\Order;

/**
 * The optional platform commission on a student payment. M3een takes no
 * commission by default (NoCommission); an academy-specific agreement can
 * bind another policy in config('m3een.payments.commission_policy').
 *
 * The commission is only recorded in the academy's ledger as an amount
 * owed; it is never deducted from the student's payment, which goes
 * straight to the academy's own merchant account. Collecting it belongs
 * to the subscription billing of phase 6.
 */
interface CommissionPolicy
{
    /** In the order's currency and minor units; 0 for none. */
    public function commissionFor(Order $order): int;
}
