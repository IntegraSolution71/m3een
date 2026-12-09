<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $provider
 * @property string $event_id
 * @property string|null $event_type
 * @property string|null $invoice_id
 * @property array<string, mixed> $payload
 * @property string $status
 * @property string|null $last_error
 * @property CarbonImmutable|null $processed_at
 */
class SaasWebhookEvent extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['provider', 'event_id', 'event_type', 'invoice_id', 'payload', 'status', 'last_error', 'processed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
