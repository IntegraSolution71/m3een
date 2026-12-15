<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A quiz, exam or assignment in a course, built from bank questions. A
 * "placement" test is taken from a public link instead (see
 * PlacementService) and never shows in the course's exam list.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string|null $lesson_id
 * @property string $title
 * @property string|null $instructions
 * @property string $type
 * @property string $status
 * @property int|null $time_limit_minutes
 * @property int|null $attempts_allowed
 * @property bool $shuffle_questions
 * @property bool $shuffle_options
 * @property int|null $pass_percent
 * @property CarbonImmutable|null $opens_at
 * @property CarbonImmutable|null $closes_at
 * @property string $results_release
 * @property bool $show_answers
 * @property CarbonImmutable|null $results_published_at
 * @property string|null $created_by
 * @property string|null $public_code
 * @property int|null $questions_count
 * @property int|null $attempts_count
 */
class Assessment extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const array TYPES = ['quiz', 'exam', 'assignment', 'placement'];

    public const array STATUSES = ['draft', 'published', 'closed'];

    public const array RELEASES = ['immediate', 'manual'];

    protected $fillable = [
        'course_id', 'lesson_id', 'title', 'instructions', 'type', 'status', 'time_limit_minutes',
        'attempts_allowed', 'shuffle_questions', 'shuffle_options', 'pass_percent', 'opens_at',
        'closes_at', 'results_release', 'show_answers', 'results_published_at', 'created_by',
    ];

    protected $attributes = [
        'type' => 'quiz',
        'status' => 'draft',
        'attempts_allowed' => 1,
        'shuffle_questions' => false,
        'shuffle_options' => false,
        'results_release' => 'immediate',
        'show_answers' => false,
    ];

    protected function casts(): array
    {
        return [
            'time_limit_minutes' => 'integer',
            'attempts_allowed' => 'integer',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'pass_percent' => 'integer',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'show_answers' => 'boolean',
            'results_published_at' => 'datetime',
        ];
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

    /** @return HasMany<AssessmentQuestion, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(AssessmentQuestion::class)->orderBy('position');
    }

    /** @return HasMany<PlacementBand, $this> */
    public function bands(): HasMany
    {
        return $this->hasMany(PlacementBand::class)->orderBy('min_percent');
    }

    /** @return HasMany<PlacementResult, $this> */
    public function placementResults(): HasMany
    {
        return $this->hasMany(PlacementResult::class);
    }

    public function isPlacement(): bool
    {
        return $this->type === 'placement';
    }

    /** Has anyone answered it, so its questions must stay as they are? */
    public function hasBeenTaken(): bool
    {
        return $this->attempts()->exists() || $this->placementResults()->exists();
    }

    /** @return HasMany<Attempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    /** Is it published and inside its open window now? */
    public function isOpen(): bool
    {
        $now = now();

        return $this->status === 'published'
            && ($this->opens_at === null || $this->opens_at->lessThanOrEqualTo($now))
            && ($this->closes_at === null || $this->closes_at->greaterThan($now));
    }

    /** May students see their scores now (grading aside)? */
    public function resultsReleased(): bool
    {
        return $this->results_release === 'immediate' || $this->results_published_at !== null;
    }
}
