<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A course's collection of questions, from which its exams are built.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $title
 * @property string|null $description
 * @property string|null $created_by
 * @property int|null $questions_count
 */
class QuestionBank extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['course_id', 'title', 'description', 'created_by'];

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'bank_id')->orderBy('position')->orderBy('created_at');
    }
}
