<?php

namespace App\Modules\Integrations\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of the academy's own HTTPS endpoints that receives signed events.
 * The signing secret is encrypted and shown to the academy only once.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $url
 * @property string|null $description
 * @property list<string> $events
 * @property string $secret_enc
 * @property bool $is_active
 * @property int $failures_in_row
 * @property CarbonImmutable|null $disabled_at
 * @property string|null $created_by
 */
class WebhookEndpoint extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['url', 'description', 'events', 'secret_enc', 'is_active', 'failures_in_row', 'disabled_at', 'created_by'];

    protected $hidden = ['secret_enc'];

    protected $attributes = ['is_active' => true, 'failures_in_row' => 0];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'secret_enc' => 'encrypted',
            'is_active' => 'boolean',
            'disabled_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id');
    }

    public function wants(string $event): bool
    {
        return $this->is_active && ($event === 'ping' || in_array($event, $this->events, true));
    }
}
