<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An in-app notification for one member. The text is not stored: the
 * screens translate "notification.<type>.title" and ".body" with the
 * values in data, so each reader sees their own language.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $membership_id
 * @property string $type
 * @property array<string, string|int|null> $data
 * @property string|null $url
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $emailed_at
 * @property CarbonImmutable $created_at
 */
class Notification extends Model
{
    use BelongsToTenant, HasUuids;

    public const array TYPES = [
        'announcement', 'live_scheduled', 'live_changed', 'live_cancelled', 'live_reminder',
        'live_recording', 'attempt_graded', 'results_released', 'payment_received', 'refund_completed',
        'billing_invoice', 'billing_payment', 'billing_payment_failed', 'billing_past_due', 'billing_read_only', 'billing_suspended',
        'support_reply', 'support_access_requested', 'receipt_submitted', 'parent_linked', 'receipt_rejected',
        'lesson_question', 'lesson_answer', 'membership_ending', 'help_request', 'help_reply',
        'weekly_at_risk', 'child_at_risk', 'child_weekly_summary',
    ];

    protected $fillable = ['membership_id', 'type', 'data', 'url', 'read_at', 'emailed_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime', 'emailed_at' => 'datetime'];
    }
}
