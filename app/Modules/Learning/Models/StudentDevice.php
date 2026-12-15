<?php

namespace App\Modules\Learning\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A device (browser) a student used for the academy's lessons. Counted
 * against the academy's device limit until staff remove it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $membership_id
 * @property string $token_hash
 * @property string $label
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $removed_at
 * @property string|null $removed_by
 */
class StudentDevice extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['membership_id', 'token_hash', 'label', 'first_seen_at', 'last_seen_at', 'removed_at', 'removed_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
    }

    /** @return array{id: string, label: string, first_seen_at: string, last_seen_at: string} */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'first_seen_at' => $this->first_seen_at->toIso8601String(),
            'last_seen_at' => $this->last_seen_at->toIso8601String(),
        ];
    }
}
