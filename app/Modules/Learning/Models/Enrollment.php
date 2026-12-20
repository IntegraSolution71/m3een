<?php

namespace App\Modules\Learning\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's place in a course. One row per student and course; a
 * revoked or expired enrollment is reactivated rather than duplicated.
 *
 * Sources: "free" (the student enrolled in a free course), "manual" (staff
 * enrolled them) and "order" (a paid order, from phase 5).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $student_membership_id
 * @property string $course_id
 * @property string|null $bundle_id
 * @property string $source
 * @property string|null $order_id
 * @property string|null $enrolled_by
 * @property string $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $renewal_reminded_at
 * @property CarbonImmutable|null $completed_at
 * @property int $progress_percent
 * @property string|null $last_lesson_id
 * @property CarbonImmutable|null $last_activity_at
 */
class Enrollment extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_COMPLETED = 'completed';

    public const string STATUS_EXPIRED = 'expired';

    public const string STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'student_membership_id', 'course_id', 'bundle_id', 'source', 'order_id', 'enrolled_by', 'status',
        'starts_at', 'expires_at', 'completed_at', 'progress_percent', 'last_lesson_id', 'last_activity_at', 'renewal_reminded_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'progress_percent' => 0,
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'renewal_reminded_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'progress_percent' => 'integer',
        ];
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

    /** @return HasMany<LessonProgress, $this> */
    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /** Whether the student may open the course's lessons right now. */
    public function grantsAccess(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return in_array($this->status, [self::STATUS_ACTIVE, self::STATUS_COMPLETED], true)
            && $this->starts_at->lessThanOrEqualTo($at)
            && ($this->expires_at === null || $this->expires_at->greaterThan($at));
    }
}
