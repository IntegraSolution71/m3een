<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question placed in an exam, with an optional points override.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $assessment_id
 * @property string $question_id
 * @property int $position
 * @property float|null $points
 * @property bool $award_full_marks
 */
class AssessmentQuestion extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['course_id', 'assessment_id', 'question_id', 'position', 'points', 'award_full_marks'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'points' => 'float', 'award_full_marks' => 'boolean'];
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class)->withTrashed();
    }

    public function effectivePoints(): float
    {
        return $this->points ?? $this->question->points;
    }
}
