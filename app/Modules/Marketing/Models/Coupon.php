<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A discount code on the academy's own sales. Percent (1-100) or a fixed
 * amount in one currency; for everything, one course or one bundle.
 * Each student may use a coupon once.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string|null $description
 * @property string $kind
 * @property int $value
 * @property string|null $currency
 * @property string $applies_to
 * @property string|null $course_id
 * @property string|null $bundle_id
 * @property int|null $max_uses
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_active
 * @property string|null $created_by
 */
class Coupon extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string PERCENT = 'percent';

    public const string FIXED = 'fixed';

    protected $fillable = ['code', 'description', 'kind', 'value', 'currency', 'applies_to', 'course_id', 'bundle_id', 'max_uses', 'starts_at', 'ends_at', 'is_active', 'created_by'];

    protected $attributes = ['applies_to' => 'all', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_uses' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function isCurrent(): bool
    {
        $now = now();

        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->lte($now))
            && ($this->ends_at === null || $this->ends_at->gt($now));
    }

    /** The discount on a price, never more than the price. */
    public function discountOn(int $priceMinor): int
    {
        $discount = $this->kind === self::PERCENT
            ? intdiv($priceMinor * $this->value, 100)
            : $this->value;

        return max(0, min($priceMinor, $discount));
    }
}
