<?php

namespace App\Modules\Support\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An academy's permission for M3een support to read its data, for a
 * limited number of hours. Asked for by staff (requested) or offered by the
 * academy; only someone with support_access.approve can make it active, and
 * they can revoke it at any time.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $requested_by
 * @property string $reason
 * @property string|null $ticket_id
 * @property int $hours
 * @property string $status
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $expires_at
 * @property string|null $revoked_by
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 */
class SupportAccessGrant extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string REQUESTED = 'requested';

    public const string ACTIVE = 'active';

    public const string DECLINED = 'declined';

    public const string REVOKED = 'revoked';

    public const string WITHDRAWN = 'withdrawn';

    protected $fillable = ['requested_by', 'reason', 'ticket_id', 'hours', 'status', 'decided_by', 'decided_at', 'expires_at', 'revoked_by', 'revoked_at'];

    protected function casts(): array
    {
        return ['hours' => 'integer', 'decided_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isInForce(): bool
    {
        return $this->status === self::ACTIVE && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /** What the academy sees: expired is shown as its own state. */
    public function displayStatus(): string
    {
        return $this->status === self::ACTIVE && ! $this->isInForce() ? 'expired' : $this->status;
    }

    /**
     * @param  Builder<SupportAccessGrant>  $query
     * @return Builder<SupportAccessGrant>
     */
    public function scopeInForce(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE)->where('expires_at', '>', now());
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<SupportTicket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class);
    }
}
