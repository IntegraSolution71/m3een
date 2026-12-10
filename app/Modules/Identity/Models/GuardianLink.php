<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $parent_membership_id
 * @property string $student_membership_id
 * @property string|null $relationship
 * @property Carbon|null $verified_at
 */
class GuardianLink extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['parent_membership_id', 'student_membership_id', 'relationship', 'verified_at'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }
}
