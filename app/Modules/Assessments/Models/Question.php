<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One question in a bank.
 *
 * Types: single (one right option), multiple (every right option and no
 * wrong one), true_false (two options, "true" and "false"), short (typed
 * answer checked against accepted answers), essay and file (graded by
 * staff).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $bank_id
 * @property string|null $topic
 * @property string $type
 * @property string $body
 * @property string|null $explanation
 * @property float $points
 * @property list<string>|null $accepted_answers
 * @property int $position
 */
class Question extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const array TYPES = ['single', 'multiple', 'true_false', 'short', 'essay', 'file'];

    /** Types with options to choose from. */
    public const array CHOICE_TYPES = ['single', 'multiple', 'true_false'];

    /** Types that staff grade by hand. */
    public const array MANUAL_TYPES = ['essay', 'file'];

    protected $fillable = ['course_id', 'bank_id', 'type', 'body', 'explanation', 'points', 'accepted_answers', 'position', 'topic'];

    protected $attributes = ['points' => 1, 'position' => 0];

    protected function casts(): array
    {
        return [
            'points' => 'float',
            'accepted_answers' => 'array',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<QuestionBank, $this> */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'bank_id');
    }

    /** @return HasMany<QuestionOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('position');
    }

    public function isChoice(): bool
    {
        return in_array($this->type, self::CHOICE_TYPES, true);
    }

    public function isManual(): bool
    {
        return in_array($this->type, self::MANUAL_TYPES, true);
    }
}
