<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A course a student must complete before enrolling in another.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $required_course_id
 */
class CoursePrerequisite extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['course_id', 'required_course_id'];
}
