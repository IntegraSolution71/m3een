<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $subscription_id
 * @property string $addon_id
 * @property int $quantity
 * @property int|null $scheduled_quantity
 * @property-read Addon $addon
 */
class SubscriptionAddon extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['subscription_id', 'addon_id', 'quantity', 'scheduled_quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'scheduled_quantity' => 'integer'];
    }

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }
}
