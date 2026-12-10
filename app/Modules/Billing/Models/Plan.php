<?php

namespace App\Modules\Billing\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A plan in M3een's catalogue. Platform data: no tenant, edited by Bedaya
 * staff. Prices and entitlements are rows of their own.
 *
 * @property string $id
 * @property string $code
 * @property array<string, string> $name
 * @property array<string, string>|null $description
 * @property string|null $tenant_type
 * @property bool $is_public
 * @property bool $is_trial
 * @property bool $is_custom
 * @property string $status
 * @property int $sort_order
 * @property-read Collection<int, PlanPrice> $prices
 * @property-read Collection<int, PlanEntitlement> $entitlements
 */
class Plan extends Model
{
    use Auditable, HasUuids;

    protected $fillable = ['code', 'name', 'description', 'tenant_type', 'is_public', 'is_trial', 'is_custom', 'status', 'sort_order'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_public' => 'boolean',
            'is_trial' => 'boolean',
            'is_custom' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<PlanPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class);
    }

    /** @return HasMany<PlanEntitlement, $this> */
    public function entitlements(): HasMany
    {
        return $this->hasMany(PlanEntitlement::class);
    }

    public static function trial(): self
    {
        return self::query()->where('is_trial', true)->firstOrFail();
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->name[$locale] ?? $this->name['en'] ?? $this->code;
    }

    /** The active price, or null when the plan has none for that interval. */
    public function priceFor(string $interval, string $currency): ?int
    {
        $price = $this->relationLoaded('prices')
            ? $this->prices->first(fn (PlanPrice $p) => $p->interval === $interval && $p->currency === $currency && $p->is_active)
            : $this->prices()->where(['interval' => $interval, 'currency' => $currency, 'is_active' => true])->first();

        return $price?->amount_minor;
    }

    /** @return array<string, int|null> */
    public function entitlementValues(): array
    {
        $rows = $this->relationLoaded('entitlements') ? $this->entitlements : $this->entitlements()->get();

        return $rows->mapWithKeys(fn (PlanEntitlement $e) => [$e->key => $e->value])->all();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Whether an academy of this type may choose it by itself. */
    public function isSelectableBy(string $tenantType): bool
    {
        return $this->isActive() && $this->is_public && ! $this->is_trial && ! $this->is_custom
            && ($this->tenant_type === null || $this->tenant_type === $tenantType);
    }
}
