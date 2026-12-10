<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $bundle_id
 * @property string $course_id
 * @property int $position
 */
class BundleItem extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['bundle_id', 'course_id', 'position'];
}
