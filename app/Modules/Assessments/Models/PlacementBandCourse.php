<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A course a placement band suggests.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $band_id
 * @property string $course_id
 * @property int $position
 */
class PlacementBandCourse extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['band_id', 'course_id', 'position'];
}
