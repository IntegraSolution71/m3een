<?php

namespace App\Modules\Learning\Models;

use App\Modules\Courses\Models\Lesson;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How far a student got in one lesson. Not audited: it changes every few
 * seconds while a video plays, and completion is visible on the enrollment.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrollment_id
 * @property string $lesson_id
 * @property string $status
 * @property int $seconds_watched
 * @property CarbonImmutable|null $completed_at
 */
class LessonProgress extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'lesson_progress';

    protected $fillable = ['enrollment_id', 'lesson_id', 'status', 'seconds_watched', 'completed_at'];

    protected $attributes = [
        'status' => 'started',
        'seconds_watched' => 0,
    ];

    protected function casts(): array
    {
        return [
            'seconds_watched' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }
}
