<?php

namespace App\Modules\Learning\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's rating (1 to 5) and optional review of a course they are
 * enrolled in. Hidden reviews are kept but not shown or averaged.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $student_membership_id
 * @property int $rating
 * @property string|null $body
 * @property CarbonImmutable|null $hidden_at
 * @property string|null $hidden_by
 * @property string|null $hidden_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class CourseReview extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['course_id', 'student_membership_id', 'rating', 'body', 'hidden_at', 'hidden_by', 'hidden_reason'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'hidden_at' => 'datetime'];
    }

    /** @param  Builder<CourseReview>  $query */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'student_membership_id');
    }
}
