<?php

namespace App\Modules\Live\Models;

use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who came to a live session, from Zoom's join and leave events and from
 * "join" clicks in M3een.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $live_session_id
 * @property string|null $membership_id
 * @property string $participant_key
 * @property string|null $display_name
 * @property CarbonImmutable|null $first_joined_at
 * @property CarbonImmutable|null $last_left_at
 * @property array<string, string|null> $segments
 * @property int $minutes
 * @property CarbonImmutable|null $clicked_join_at
 */
class LiveSessionAttendee extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'live_session_id', 'membership_id', 'participant_key', 'display_name', 'first_joined_at',
        'last_left_at', 'segments', 'minutes', 'clicked_join_at',
    ];

    protected $attributes = ['segments' => '{}', 'minutes' => 0];

    protected function casts(): array
    {
        return [
            'first_joined_at' => 'datetime',
            'last_left_at' => 'datetime',
            'segments' => 'array',
            'minutes' => 'integer',
            'clicked_join_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
