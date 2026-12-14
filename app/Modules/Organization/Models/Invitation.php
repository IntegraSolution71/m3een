<?php

namespace App\Modules\Organization\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Role;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invitation to join the academy with a role. Only the SHA-256 of the
 * token is stored; the token itself is in the e-mail.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $email
 * @property string $role_id
 * @property string|null $branch_id
 * @property string|null $department_id
 * @property string $token_hash
 * @property string|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property string|null $accepted_membership_id
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 */
class Invitation extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'academy_invitations';

    protected $fillable = ['email', 'role_id', 'branch_id', 'department_id', 'token_hash', 'invited_by', 'expires_at', 'accepted_at', 'accepted_membership_id', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function state(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
