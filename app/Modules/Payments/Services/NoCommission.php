<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Models\Order;

/** The default: no commission on student payments. */
class NoCommission implements CommissionPolicy
{
    public function commissionFor(Order $order): int
    {
        return 0;
    }
}
