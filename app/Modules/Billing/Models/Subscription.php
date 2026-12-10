<?php

namespace App\Modules\Billing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The academy's M3een subscription. One per academy. Status changes only
 * through SubscriptionLifecycle, which keeps tenants.status in step.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $plan_id
 * @property string $status
 * @property string $kind
 * @property string|null $interval
 * @property string $currency
 * @property int|null $price_override_minor
 * @property int $period_amount_minor
 * @property CarbonImmutable|null $current_period_start
 * @property CarbonImmutable|null $current_period_end
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $grace_ends_at
 * @property CarbonImmutable|null $read_only_ends_at
 * @property bool $auto_renew
 * @property bool $cancel_at_period_end
 * @property string|null $cancel_reason
 * @property string|null $scheduled_plan_id
 * @property string|null $scheduled_interval
 * @property string|null $contract_reference
 * @property string|null $contract_notes
 * @property CarbonImmutable|null $locked_at
 * @property string|null $lock_reason
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $suspended_at
 * @property CarbonImmutable|null $activated_at
 * @property-read Plan $plan
 * @property-read Plan|null $scheduledPlan
 * @property-read Collection<int, SubscriptionAddon> $addons
 */
class Subscription extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string TRIALING = 'trialing';

    public const string ACTIVE = 'active';

    public const string PAST_DUE = 'past_due';

    public const string READ_ONLY = 'read_only';

    public const string SUSPENDED = 'suspended';

    public const string CANCELLED = 'cancelled';

    /** tenants.status for each subscription status. */
    public const array TENANT_STATUS = [
        self::TRIALING => 'trial',
        self::ACTIVE => 'active',
        self::PAST_DUE => 'past_due',
        self::READ_ONLY => 'read_only',
        self::SUSPENDED => 'suspended',
        self::CANCELLED => 'cancelled',
    ];

    protected $fillable = [
        'plan_id', 'status', 'kind', 'interval', 'currency', 'price_override_minor', 'period_amount_minor',
        'current_period_start', 'current_period_end', 'trial_ends_at', 'grace_ends_at', 'read_only_ends_at',
        'auto_renew', 'cancel_at_period_end', 'cancel_reason', 'scheduled_plan_id', 'scheduled_interval',
        'contract_reference', 'contract_notes', 'locked_at', 'lock_reason', 'cancelled_at', 'suspended_at', 'activated_at',
    ];

    protected function casts(): array
    {
        return [
            'price_override_minor' => 'integer',
            'period_amount_minor' => 'integer',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'trial_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'read_only_ends_at' => 'datetime',
            'auto_renew' => 'boolean',
            'cancel_at_period_end' => 'boolean',
            'locked_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'suspended_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public static function current(): ?self
    {
        return self::query()->with('plan')->first();
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function scheduledPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'scheduled_plan_id');
    }

    /** @return HasMany<SubscriptionAddon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(SubscriptionAddon::class);
    }

    /** A paid period is running (active, or past due inside its grace). */
    public function hasPaidPeriod(): bool
    {
        return in_array($this->status, [self::ACTIVE, self::PAST_DUE], true) && $this->current_period_end !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
