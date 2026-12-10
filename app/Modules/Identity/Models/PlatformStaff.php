<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Bedaya staff member. Rows are written by `php artisan m3een:staff`
 * through the migrator connection; the app role can only read them.
 *
 * @property string $user_id
 * @property string $role
 * @property bool $mfa_enforced
 */
class PlatformStaff extends Model
{
    protected $table = 'platform_staff';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['user_id', 'role', 'mfa_enforced'];

    protected function casts(): array
    {
        return ['mfa_enforced' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        return config("m3een.roles.platform.{$this->role}.permissions", []);
    }
}
