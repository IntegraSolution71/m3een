<?php

namespace App\Modules\Messaging\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One SMS or WhatsApp message to one member, with the provider's status.
 * Only the last digits of the number are kept here.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $notification_id
 * @property string $membership_id
 * @property string $channel
 * @property string $via
 * @property string|null $integration_account_id
 * @property string $to_hint
 * @property string $status
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property CarbonImmutable|null $not_before
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable $created_at
 */
class MessageDelivery extends Model
{
    use BelongsToTenant, HasUuids;

    public const string QUEUED = 'queued';

    public const string SENT = 'sent';

    public const string DELIVERED = 'delivered';

    public const string READ = 'read';

    public const string FAILED = 'failed';

    public const string SKIPPED = 'skipped';

    /** Later statuses never go back to earlier ones. */
    public const array RANK = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4, 'skipped' => 4];

    protected $fillable = ['notification_id', 'membership_id', 'channel', 'via', 'integration_account_id', 'to_hint', 'status', 'provider_message_id', 'error', 'not_before', 'sent_at', 'delivered_at'];

    protected $attributes = ['status' => 'queued', 'via' => 'academy'];

    protected function casts(): array
    {
        return [
            'not_before' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
        ];
    }
}
