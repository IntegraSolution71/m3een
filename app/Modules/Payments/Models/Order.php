<?php

namespace App\Modules\Payments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's purchase of a course or bundle from the academy, paid
 * through the academy's own gateway account.
 *
 * pending -> paid -> (partially_)refunded
 *         -> failed | cancelled | expired
 *
 * Only a signed gateway webhook or a server-side status query moves an
 * order to paid; the browser's return from the gateway never does.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $student_membership_id
 * @property string|null $payer_membership_id
 * @property string|null $branch_id
 * @property string $status
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $total_minor
 * @property string $currency
 * @property string|null $gateway_account_id
 * @property string|null $coupon_id
 * @property string|null $marketing_link_id
 * @property string|null $provider
 * @property string|null $mode
 * @property string|null $gateway_ref
 * @property string|null $gateway_order_ref
 * @property string|null $checkout_url
 * @property int $paid_minor
 * @property int $refunded_minor
 * @property int $commission_minor
 * @property string|null $failure_reason
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $fulfilled_at
 * @property CarbonImmutable|null $last_checked_at
 * @property string $locale
 * @property CarbonImmutable $created_at
 */
class Order extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string PENDING = 'pending';

    public const string PAID = 'paid';

    public const string FAILED = 'failed';

    public const string CANCELLED = 'cancelled';

    public const string EXPIRED = 'expired';

    public const string REFUNDED = 'refunded';

    public const string PARTIALLY_REFUNDED = 'partially_refunded';

    public const array STATUSES = [self::PENDING, self::PAID, self::FAILED, self::CANCELLED, self::EXPIRED, self::REFUNDED, self::PARTIALLY_REFUNDED];

    protected $fillable = [
        'number', 'student_membership_id', 'branch_id', 'status', 'subtotal_minor', 'discount_minor', 'total_minor', 'currency',
        'gateway_account_id', 'provider', 'mode', 'gateway_ref', 'gateway_order_ref', 'checkout_url', 'paid_minor', 'refunded_minor',
        'commission_minor', 'failure_reason', 'expires_at', 'paid_at', 'fulfilled_at', 'last_checked_at', 'locale', 'coupon_id', 'marketing_link_id', 'payer_membership_id',
    ];

    protected $hidden = ['checkout_url'];

    protected $attributes = ['status' => self::PENDING, 'discount_minor' => 0, 'paid_minor' => 0, 'refunded_minor' => 0, 'commission_minor' => 0];

    protected function casts(): array
    {
        return [
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'total_minor' => 'integer',
            'paid_minor' => 'integer',
            'refunded_minor' => 'integer',
            'commission_minor' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<PaymentTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'student_membership_id');
    }

    /** @return BelongsTo<Membership, $this> who paid, when not the student (a parent) */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'payer_membership_id');
    }

    /** @return BelongsTo<GatewayAccount, $this> */
    public function gatewayAccount(): BelongsTo
    {
        return $this->belongsTo(GatewayAccount::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** Paid at some point (including partly or fully refunded since). */
    public function wasPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function refundableMinor(): int
    {
        return max(0, $this->paid_minor - $this->refunded_minor);
    }

    /** Branch-scoped staff see orders of their branch; a student their own. */
    public function scope(): ResourceScope
    {
        return new ResourceScope(branchId: $this->branch_id, subjectMembershipId: $this->student_membership_id);
    }
}
