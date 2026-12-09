<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One sitting of an exam by a student.
 *
 * in_progress: started, answers can still be saved until deadline_at;
 * submitted:   handed in, some answers still need a grader;
 * graded:      every answer has a score.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $assessment_id
 * @property string $student_membership_id
 * @property int $number
 * @property string $status
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $deadline_at
 * @property CarbonImmutable|null $submitted_at
 * @property bool $auto_submitted
 * @property list<array{question_id: string, option_ids: list<string>}> $layout
 * @property float|null $score
 * @property float $max_score
 * @property bool|null $passed
 * @property CarbonImmutable|null $graded_at
 * @property string|null $graded_by
 */
class Attempt extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string IN_PROGRESS = 'in_progress';

    public const string SUBMITTED = 'submitted';

    public const string GRADED = 'graded';

    protected $fillable = [
        'assessment_id', 'student_membership_id', 'number', 'status', 'started_at', 'deadline_at',
        'submitted_at', 'auto_submitted', 'layout', 'score', 'max_score', 'passed', 'graded_at', 'graded_by',
    ];

    protected $attributes = ['status' => self::IN_PROGRESS, 'auto_submitted' => false];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'auto_submitted' => 'boolean',
            'layout' => 'array',
            'score' => 'float',
            'max_score' => 'float',
            'passed' => 'boolean',
            'graded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class)->withTrashed();
    }

    /** @return BelongsTo<Membership, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'student_membership_id');
    }

    /** @return HasMany<AttemptAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::IN_PROGRESS;
    }

    /** Has the clock run out (with a short grace for the last save)? */
    public function timeIsUp(int $graceSeconds = 0): bool
    {
        return $this->deadline_at !== null && $this->deadline_at->addSeconds($graceSeconds)->isPast();
    }

    public function percent(): ?int
    {
        if ($this->score === null || $this->max_score <= 0) {
            return null;
        }

        return (int) floor($this->score * 100 / $this->max_score);
    }
}
