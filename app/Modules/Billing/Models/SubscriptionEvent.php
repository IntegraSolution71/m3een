<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $subscription_id
 * @property string $type
 * @property string|null $from_status
 * @property string|null $to_status
 * @property array<string, mixed>|null $data
 * @property string|null $actor_user_id
 * @property CarbonImmutable $occurred_at
 */
class SubscriptionEvent extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['subscription_id', 'type', 'from_status', 'to_status', 'data', 'actor_user_id', 'occurred_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'occurred_at' => 'datetime'];
    }
}
