<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A way an academy groups its catalogue (table course_categories).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $parent_id
 * @property string $slug
 * @property int $sort_order
 */
class CourseCategory extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'course_categories';

    protected $fillable = ['parent_id', 'name', 'slug', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /** @return HasMany<Course, $this> */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'category_id');
    }
}
