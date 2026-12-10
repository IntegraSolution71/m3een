<?php

namespace App\Modules\Payments\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One transaction at the gateway: a charge or a refund. Unique per
 * (provider, type, gateway id), so a repeated webhook or status check
 * never records the same money twice.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string|null $gateway_account_id
 * @property string|null $refund_id
 * @property string $provider
 * @property string $type
 * @property string $gateway_ref
 * @property int $amount_minor
 * @property int|null $fee_minor
 * @property string $currency
 * @property string $status
 * @property string $confirmed_by
 * @property string|null $payment_method
 * @property array<string, mixed>|null $raw
 * @property CarbonImmutable $occurred_at
 */
class PaymentTransaction extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['order_id', 'gateway_account_id', 'refund_id', 'provider', 'type', 'gateway_ref', 'amount_minor', 'fee_minor', 'currency', 'status', 'confirmed_by', 'payment_method', 'raw', 'occurred_at'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'fee_minor' => 'integer', 'raw' => 'array', 'occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
