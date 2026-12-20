<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A package of courses sold or given together. Enrolling in a bundle
 * enrolls the student in each of its courses, and each of those
 * enrollments remembers the bundle.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $slug
 * @property string $title
 * @property string|null $description
 * @property int $price_minor
 * @property string $currency
 * @property string $status
 * @property int|null $access_days
 * @property bool $renews
 * @property CarbonImmutable|null $published_at
 */
class Bundle extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const array STATUSES = ['draft', 'published', 'archived'];

    protected $fillable = ['slug', 'title', 'description', 'price_minor', 'currency', 'status', 'access_days', 'renews', 'published_at'];

    protected $attributes = ['status' => 'draft', 'price_minor' => 0, 'currency' => 'EGP'];

    protected function casts(): array
    {
        return ['price_minor' => 'integer', 'access_days' => 'integer', 'renews' => 'boolean', 'published_at' => 'datetime'];
    }

    /** @return BelongsToMany<Course, $this> */
    public function courses(): BelongsToMany
    {
        // bundle_items rows are tenant rows themselves (row-level security
        // and composite keys), so no extra tenant filter is needed here.
        return $this->belongsToMany(Course::class, 'bundle_items')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    /**
     * @param  Builder<Bundle>  $query
     * @return Builder<Bundle>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function isFree(): bool
    {
        return $this->price_minor === 0;
    }
}
