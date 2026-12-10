<?php

namespace App\Modules\Payments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A difference between M3een's records and the gateway's, for the
 * academy's finance staff to look at. Opened once per order and kind
 * until it is resolved.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string $kind
 * @property string|null $expected
 * @property string|null $actual
 * @property string|null $gateway_ref
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $resolved_by
 * @property string|null $resolution_note
 */
class ReconciliationIssue extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'payment_reconciliation_issues';

    protected $fillable = ['order_id', 'kind', 'expected', 'actual', 'gateway_ref', 'detected_at', 'resolved_at', 'resolved_by', 'resolution_note'];

    protected function casts(): array
    {
        return ['detected_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
