<?php

namespace App\Modules\Learning\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question asked under a lesson.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $lesson_id
 * @property string $author_membership_id
 * @property string $body
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $hidden_at
 * @property string|null $hidden_by
 * @property CarbonImmutable $created_at
 */
class LessonQuestion extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['course_id', 'lesson_id', 'author_membership_id', 'body', 'answered_at', 'hidden_at', 'hidden_by'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'hidden_at' => 'datetime'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_membership_id');
    }

    /** @return HasMany<LessonAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(LessonAnswer::class, 'question_id')->orderBy('created_at');
    }
}
