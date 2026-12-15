<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A one-time code a student gives a parent so the parent can link
 * themselves. Only the hash of the code is stored.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $student_membership_id
 * @property string $code_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property string|null $used_by
 */
class GuardianInvite extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['student_membership_id', 'code_hash', 'expires_at', 'used_at', 'used_by'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
