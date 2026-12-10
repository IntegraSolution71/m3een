<?php

namespace App\Modules\Classes\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\Membership;
use App\Modules\Organization\Models\Branch;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A class: a group of students taught together by a teacher, optionally
 * tied to a course and a branch. Sessions and attendance hang off it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $course_id
 * @property string|null $branch_id
 * @property string|null $teacher_membership_id
 * @property string|null $location
 * @property int|null $members_count
 */
class ClassGroup extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = ['name', 'course_id', 'branch_id', 'teacher_membership_id', 'location'];

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'teacher_membership_id');
    }

    /** @return HasMany<ClassGroupMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(ClassGroupMember::class);
    }

    /** @return HasMany<ClassSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /** "own" is the class teacher; "branch" is the class branch. */
    public function scopeFor(): ResourceScope
    {
        return new ResourceScope(
            branchId: $this->branch_id,
            ownerMembershipId: $this->teacher_membership_id,
            assignedMembershipIds: $this->teacher_membership_id === null ? [] : [$this->teacher_membership_id],
        );
    }
}
