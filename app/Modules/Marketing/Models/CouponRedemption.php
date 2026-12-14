<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A coupon used: written when the order is paid, or at once when the
 * coupon made the item free. Append-only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $coupon_id
 * @property string $membership_id
 * @property string|null $order_id
 * @property int $discount_minor
 * @property string $currency
 */
class CouponRedemption extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['coupon_id', 'membership_id', 'order_id', 'discount_minor', 'currency'];

    protected function casts(): array
    {
        return ['discount_minor' => 'integer'];
    }
}
