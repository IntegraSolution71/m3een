<?php

namespace App\Modules\Support\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A conversation between an academy and M3een support. It belongs to the
 * academy: staff read and answer it inside the academy's own scope.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string|null $opened_by
 * @property string $subject
 * @property string $category
 * @property string $priority
 * @property string $status
 * @property string|null $assigned_staff_id
 * @property Carbon $last_message_at
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 */
class SupportTicket extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string OPEN = 'open';

    public const string ANSWERED = 'answered';

    public const string CLOSED = 'closed';

    public const array CATEGORIES = ['billing', 'technical', 'domains', 'payments', 'account', 'other'];

    public const array PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected $fillable = ['number', 'opened_by', 'subject', 'category', 'priority', 'status', 'assigned_staff_id', 'last_message_at', 'closed_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return HasMany<SupportTicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class, 'ticket_id');
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }
}
