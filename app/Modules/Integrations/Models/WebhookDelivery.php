<?php

namespace App\Modules\Integrations\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One event sent (or to be sent) to one endpoint, with its attempts.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $endpoint_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property int|null $response_code
 * @property string|null $last_error
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable $created_at
 */
class WebhookDelivery extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PENDING = 'pending';

    public const string DELIVERED = 'delivered';

    public const string FAILED = 'failed';

    protected $fillable = ['endpoint_id', 'event', 'payload', 'status', 'attempts', 'response_code', 'last_error', 'next_attempt_at', 'delivered_at'];

    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'next_attempt_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
        ];
    }
}
