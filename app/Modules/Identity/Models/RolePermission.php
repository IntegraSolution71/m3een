<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $role_id
 * @property string $permission_key
 * @property string $scope
 */
class RolePermission extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array SCOPES = ['all', 'branch', 'own', 'assigned', 'self', 'children'];

    protected $fillable = ['role_id', 'permission_key', 'scope'];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
