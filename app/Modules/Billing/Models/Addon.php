<?php

namespace App\Modules\Billing\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A pack that raises one entitlement by a fixed amount per unit (storage,
 * bandwidth, students, a teacher seat, a custom domain).
 *
 * @property string $id
 * @property string $code
 * @property array<string, string> $name
 * @property string $entitlement_key
 * @property int $increment
 * @property list<string> $plan_codes
 * @property int $max_quantity
 * @property string $status
 * @property int $sort_order
 * @property-read Collection<int, AddonPrice> $prices
 */
class Addon extends Model
{
    use Auditable, HasUuids;

    protected $fillable = ['code', 'name', 'entitlement_key', 'increment', 'plan_codes', 'max_quantity', 'status', 'sort_order'];

    protected function casts(): array
    {
        return ['name' => 'array', 'plan_codes' => 'array', 'increment' => 'integer', 'max_quantity' => 'integer', 'sort_order' => 'integer'];
    }

    /** @return HasMany<AddonPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(AddonPrice::class);
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->name[$locale] ?? $this->name['en'] ?? $this->code;
    }

    public function priceFor(string $interval, string $currency): ?int
    {
        $price = $this->relationLoaded('prices')
            ? $this->prices->first(fn (AddonPrice $p) => $p->interval === $interval && $p->currency === $currency)
            : $this->prices()->where(['interval' => $interval, 'currency' => $currency])->first();

        return $price?->amount_minor;
    }

    public function availableOn(Plan $plan): bool
    {
        return $this->status === 'active' && in_array($plan->code, $this->plan_codes, true);
    }
}
