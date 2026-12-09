<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An invoice from Bedaya to an academy for M3een. Never an academy's
 * own sale (those are orders).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $subscription_id
 * @property string $number
 * @property string $purpose
 * @property string $status
 * @property string $currency
 * @property int $subtotal_minor
 * @property int $credit_minor
 * @property int $total_minor
 * @property string|null $plan_id
 * @property string|null $interval
 * @property CarbonImmutable|null $period_start
 * @property CarbonImmutable|null $period_end
 * @property CarbonImmutable $due_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $voided_at
 * @property string|null $paid_via
 * @property string|null $provider
 * @property string|null $gateway_ref
 * @property string|null $gateway_order_ref
 * @property string|null $checkout_url
 * @property CarbonImmutable|null $last_checked_at
 * @property string|null $review_reason
 * @property string|null $notes
 * @property string|null $issued_by
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, SaasInvoiceLine> $lines
 * @property-read Collection<int, SaasPayment> $payments
 * @property-read Plan|null $plan
 */
class SaasInvoice extends Model
{
    use BelongsToTenant, HasUuids;

    public const string NEW_PERIOD = 'new_period';

    public const string RENEWAL = 'renewal';

    public const string ADDON = 'addon';

    public const string SERVICE = 'service';

    protected $fillable = [
        'subscription_id', 'number', 'purpose', 'status', 'currency', 'subtotal_minor', 'credit_minor', 'total_minor',
        'plan_id', 'interval', 'period_start', 'period_end', 'due_at', 'paid_at', 'voided_at', 'paid_via',
        'provider', 'gateway_ref', 'gateway_order_ref', 'checkout_url', 'last_checked_at', 'review_reason', 'notes', 'issued_by',
    ];

    protected $hidden = ['checkout_url'];

    protected function casts(): array
    {
        return [
            'subtotal_minor' => 'integer',
            'credit_minor' => 'integer',
            'total_minor' => 'integer',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /** @return HasMany<SaasInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaasInvoiceLine::class, 'invoice_id');
    }

    /** @return HasMany<SaasPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SaasPayment::class, 'invoice_id');
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** What Bedaya's ledger files the revenue under. */
    public function revenueType(): string
    {
        return match ($this->purpose) {
            self::ADDON => 'addon',
            self::SERVICE => 'service',
            default => 'subscription',
        };
    }
}
