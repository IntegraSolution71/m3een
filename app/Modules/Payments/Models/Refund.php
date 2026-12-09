<?php

namespace App\Modules\Payments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A refund of an order, through the same gateway account it was paid to.
 *
 * requested -> rejected
 *           -> processing -> succeeded | failed
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property int $amount_minor
 * @property string $currency
 * @property string $reason
 * @property string $status
 * @property bool $revoke_access
 * @property string|null $requested_by
 * @property string|null $decided_by
 * @property string|null $decision_note
 * @property string|null $gateway_ref
 * @property string|null $failure_reason
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 */
class Refund extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string REQUESTED = 'requested';

    public const string REJECTED = 'rejected';

    public const string PROCESSING = 'processing';

    public const string SUCCEEDED = 'succeeded';

    public const string FAILED = 'failed';

    protected $fillable = ['order_id', 'amount_minor', 'currency', 'reason', 'status', 'revoke_access', 'requested_by', 'decided_by', 'decision_note', 'gateway_ref', 'failure_reason', 'decided_at', 'completed_at'];

    protected $attributes = ['status' => self::REQUESTED, 'revoke_access' => true];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'revoke_access' => 'boolean', 'decided_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::REQUESTED, self::PROCESSING], true);
    }
}
