<?php

namespace App\Modules\Billing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A negotiated value for one entitlement, replacing plan plus add-ons.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $key
 * @property int|null $value
 * @property string $reason
 * @property string|null $approved_by
 * @property CarbonImmutable|null $expires_at
 */
class EntitlementOverride extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'tenant_entitlement_overrides';

    protected $fillable = ['key', 'value', 'reason', 'approved_by', 'expires_at'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'expires_at' => 'datetime'];
    }

    public function isInForce(): bool
    {
        return $this->expires_at === null || $this->expires_at->isFuture();
    }
}
