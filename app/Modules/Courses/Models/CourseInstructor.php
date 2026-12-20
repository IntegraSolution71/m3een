<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A teacher (lead) or teaching assistant (assistant) on a course.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $membership_id
 * @property string $role
 * @property string|null $revenue_share_percent decimal as a string, e.g. "30.00"
 */
class CourseInstructor extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array ROLES = ['lead', 'assistant'];

    protected $fillable = ['course_id', 'membership_id', 'role', 'revenue_share_percent'];

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
