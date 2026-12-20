<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's answer to one question of an attempt. Saving answers is
 * frequent and is not written to the audit log; grading is (see Grader).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $attempt_id
 * @property string $question_id
 * @property list<string>|null $selected_option_ids
 * @property string|null $text
 * @property string|null $file_id
 * @property float $points
 * @property float|null $auto_score
 * @property float|null $manual_score
 * @property string|null $feedback
 * @property string|null $graded_by
 * @property CarbonImmutable|null $graded_at
 */
class AttemptAnswer extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'attempt_id', 'question_id', 'selected_option_ids', 'text', 'file_id', 'points',
        'auto_score', 'manual_score', 'feedback', 'graded_by', 'graded_at',
    ];

    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'points' => 'float',
            'auto_score' => 'float',
            'manual_score' => 'float',
            'graded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Attempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class)->withTrashed();
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** The score that counts: a grader's score wins over the automatic one. */
    public function score(): ?float
    {
        return $this->manual_score ?? $this->auto_score;
    }
}
