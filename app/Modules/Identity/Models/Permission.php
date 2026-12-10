<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Platform catalog entry. Written only by PermissionCatalogSeeder.
 *
 * @property string $key
 * @property string $realm
 * @property string $module
 * @property array{ar: string, en: string} $description
 */
class Permission extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'realm', 'module', 'description'];

    protected function casts(): array
    {
        return ['description' => 'array'];
    }
}
