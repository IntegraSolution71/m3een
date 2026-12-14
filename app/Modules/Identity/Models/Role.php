<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $key
 * @property array{ar?: string, en?: string} $name
 * @property bool $is_system
 */
class Role extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['key', 'name', 'is_system'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'is_system' => 'boolean',
        ];
    }

    /** @return HasMany<RolePermission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    /** @return HasMany<MembershipRole, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(MembershipRole::class);
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->name[$locale] ?? $this->name['en'] ?? $this->key;
    }
}
