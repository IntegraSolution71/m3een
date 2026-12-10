<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A person's place in one academy. One user can hold memberships in many
 * academies, each with its own roles.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $status
 * @property string|null $invited_by
 * @property Carbon|null $joined_at
 */
class Membership extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_INVITED = 'invited';

    public const string STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['user_id', 'status', 'invited_by', 'joined_at'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MembershipRole, $this> */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(MembershipRole::class);
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'student_membership_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @return list<string> */
    public function roleKeys(): array
    {
        return array_values($this->roleAssignments()
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->distinct()
            ->pluck('roles.key')
            ->map(fn ($key): string => (string) $key)
            ->all());
    }

    public function hasRole(string $key): bool
    {
        return in_array($key, $this->roleKeys(), true);
    }
}
