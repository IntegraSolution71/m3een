<?php

namespace App\Modules\Payments\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A gateway webhook whose signature was valid, stored before it is
 * processed. Unique per (provider, event id): a repeated delivery finds
 * the stored row and changes nothing.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $gateway_account_id
 * @property string $provider
 * @property string $event_id
 * @property string|null $event_type
 * @property string|null $order_id
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable $created_at
 */
class WebhookEvent extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'payment_webhook_events';

    protected $fillable = ['gateway_account_id', 'provider', 'event_id', 'event_type', 'order_id', 'payload', 'status', 'attempts', 'last_error', 'processed_at'];

    protected $attributes = ['status' => 'received', 'attempts' => 0];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'processed_at' => 'datetime'];
    }
}
