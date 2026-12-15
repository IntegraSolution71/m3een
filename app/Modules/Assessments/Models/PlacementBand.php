<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A score band of a placement test: from min_percent up to the next band's
 * min_percent, with the courses to suggest.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $assessment_id
 * @property int $min_percent
 * @property string $label
 * @property string|null $message
 */
class PlacementBand extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['assessment_id', 'min_percent', 'label', 'message'];

    protected function casts(): array
    {
        return ['min_percent' => 'integer'];
    }

    /** @return BelongsToMany<Course, $this> */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'placement_band_courses', 'band_id', 'course_id')
            ->orderByPivot('position');
    }
}
