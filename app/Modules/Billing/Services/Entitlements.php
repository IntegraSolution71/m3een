<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Exceptions\LimitReached;
use App\Modules\Billing\Models\EntitlementOverride;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionAddon;
use App\Modules\Tenancy\TenantContext;

/**
 * What the academy in scope may use: its plan's values, plus its add-ons,
 * replaced by any negotiated override still in force. Limits are checked
 * here before something new is created; nothing that already exists is
 * ever removed or hidden because a limit was lowered.
 */
class Entitlements
{
    /** @var array<string, array<string, int|null>> per academy id */
    private array $cache = [];

    public function __construct(
        private readonly TenantContext $context,
        private readonly UsageMeter $usage,
        private readonly BillingSettings $settings,
    ) {}

    /** @return array<string, int|null> every key in config/m3een/entitlements.php */
    public function all(): array
    {
        $tenantId = $this->context->require()->id;

        return $this->cache[$tenantId] ??= $this->compute();
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    /** null: unlimited. */
    public function limit(string $key): ?int
    {
        $all = $this->all();

        // A missing key grants nothing; a null value is unlimited.
        return array_key_exists($key, $all) ? $all[$key] : 0;
    }

    public function allows(string $feature): bool
    {
        $value = $this->limit($feature);

        return $value === null || $value >= 1;
    }

    /** The limit in the unit usage is measured in (bytes for gb). */
    public function limitInUsageUnits(string $key): ?int
    {
        $limit = $this->limit($key);
        if ($limit === null) {
            return null;
        }

        return (config("m3een.entitlements.{$key}.unit") === 'gb') ? $limit * UsageMeter::GB : $limit;
    }

    /**
     * Refuses when adding $adding more would pass the limit.
     *
     * @throws LimitReached
     */
    public function ensureRoom(string $key, int $adding = 1): void
    {
        $limit = $this->limitInUsageUnits($key);
        if ($limit === null) {
            return;
        }

        if ($this->usage->usage($key) + $adding > $limit) {
            throw new LimitReached($key, $this->limit($key));
        }
    }

    /** @throws LimitReached */
    public function ensureFeature(string $feature): void
    {
        if (! $this->allows($feature)) {
            throw new LimitReached($feature, 0);
        }
    }

    /**
     * Every limit with its use, for the plan page and the warning banner.
     *
     * @return list<array{key: string, type: string, unit: string|null, limit: int|null, used: int|null, percent: int|null, warning: bool, full: bool}>
     */
    public function summary(): array
    {
        $warnAt = $this->settings->int('limit_warning_percent');
        $rows = [];

        foreach (config('m3een.entitlements') as $key => $definition) {
            $limit = $this->limit($key);

            if ($definition['type'] === 'feature') {
                $rows[] = ['key' => $key, 'type' => 'feature', 'unit' => null, 'limit' => $limit, 'used' => null, 'percent' => null, 'warning' => false, 'full' => false];

                continue;
            }

            $used = $this->usage->usage($key);
            $cap = $this->limitInUsageUnits($key);
            $percent = $cap === null ? null : ($cap === 0 ? ($used > 0 ? 100 : 0) : (int) floor($used * 100 / $cap));

            $rows[] = [
                'key' => $key,
                'type' => 'limit',
                'unit' => $definition['unit'] ?? 'count',
                'limit' => $limit,
                'used' => $used,
                'percent' => $percent,
                'warning' => $percent !== null && $cap > 0 && $percent >= $warnAt,
                'full' => $cap !== null && $used >= $cap,
            ];
        }

        return $rows;
    }

    /** @return array<string, int|null> */
    private function compute(): array
    {
        $subscription = Subscription::current();
        $plan = $subscription !== null ? $subscription->plan : Plan::trial();

        $values = [];
        foreach (array_keys(config('m3een.entitlements')) as $key) {
            $values[(string) $key] = 0;
        }
        foreach ($plan->entitlementValues() as $key => $value) {
            if (array_key_exists($key, $values)) {
                $values[$key] = $value;
            }
        }

        if ($subscription !== null) {
            $addons = SubscriptionAddon::query()->with('addon')->where('subscription_id', $subscription->id)->where('quantity', '>', 0)->get();
            foreach ($addons as $row) {
                $key = $row->addon->entitlement_key;
                if (array_key_exists($key, $values) && $values[$key] !== null) {
                    $values[$key] += $row->quantity * $row->addon->increment;
                }
            }
        }

        foreach (EntitlementOverride::query()->get() as $override) {
            if ($override->isInForce() && array_key_exists($override->key, $values)) {
                $values[$override->key] = $override->value;
            }
        }

        return $values;
    }
}
