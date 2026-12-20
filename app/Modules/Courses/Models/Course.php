<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Learning\Models\CourseReview;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A course in an academy's catalogue. Prices are kept in minor units
 * (piasters, cents) of the course currency; payment arrives in phase 5,
 * so until then a priced course is enrolled manually by staff.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $slug
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $description
 * @property string|null $cover_file_id
 * @property string|null $category_id
 * @property string|null $subject_id
 * @property string|null $branch_id
 * @property string|null $department_id
 * @property string|null $owner_membership_id
 * @property string $level
 * @property string|null $grade
 * @property string|null $promo_video_url
 * @property string $language
 * @property string $status
 * @property string $visibility
 * @property int $price_minor
 * @property int|null $compare_price_minor
 * @property list<string> $outcomes
 * @property list<string> $requirements
 * @property list<string> $audience
 * @property string $currency
 * @property bool $sequential
 * @property int|null $access_days
 * @property bool $certificate_enabled
 * @property string|null $certificate_template_id
 * @property CarbonImmutable|null $published_at
 * @property int|null $lessons_count
 * @property int|null $students_count
 */
class Course extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const array STATUSES = ['draft', 'published', 'archived'];

    public const array VISIBILITIES = ['public', 'unlisted', 'private'];

    public const array LEVELS = ['all', 'beginner', 'intermediate', 'advanced'];

    protected $fillable = [
        'slug', 'title', 'subtitle', 'description', 'cover_file_id', 'category_id', 'subject_id',
        'branch_id', 'department_id', 'owner_membership_id', 'level', 'language', 'status',
        'visibility', 'price_minor', 'currency', 'sequential', 'access_days', 'published_at',
        'certificate_enabled', 'certificate_template_id', 'compare_price_minor', 'outcomes',
        'requirements', 'audience', 'grade', 'promo_video_url',
    ];

    protected $attributes = [
        'status' => 'draft',
        'visibility' => 'public',
        'level' => 'all',
        'price_minor' => 0,
        'currency' => 'EGP',
        'sequential' => false,
        'certificate_enabled' => false,
        'outcomes' => '[]',
        'requirements' => '[]',
        'audience' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'sequential' => 'boolean',
            'certificate_enabled' => 'boolean',
            'access_days' => 'integer',
            'published_at' => 'datetime',
            'compare_price_minor' => 'integer',
            'outcomes' => 'array',
            'requirements' => 'array',
            'audience' => 'array',
        ];
    }

    /** @return HasMany<CourseReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(CourseReview::class);
    }

    /** @return HasMany<CourseSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('position')->orderBy('created_at');
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /** @return HasMany<CourseInstructor, $this> */
    public function instructors(): HasMany
    {
        return $this->hasMany(CourseInstructor::class);
    }

    /** @return BelongsToMany<Course, $this> */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_prerequisites', 'course_id', 'required_course_id')
            ->withPivot('tenant_id');
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return BelongsTo<CourseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CourseCategory::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'cover_file_id');
    }

    /**
     * Courses anyone may see in the public catalogue.
     *
     * @param  Builder<Course>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->where('status', 'published')->where('visibility', 'public');
    }

    /** A published course that can be opened by link (public or unlisted). */
    public function isOpenToVisitors(): bool
    {
        return $this->status === 'published' && $this->visibility !== 'private';
    }

    public function isFree(): bool
    {
        return $this->price_minor === 0;
    }

    /**
     * The record as the permission checks see it for one member: its
     * branch, its owner, and the instructors assigned to it. A lead
     * instructor counts as an owner, so a teacher whom an admin put in
     * charge of a course can edit it with the "own" scope.
     */
    public function scopeFor(?string $membershipId): ResourceScope
    {
        $instructors = $this->instructors()->get(['membership_id', 'role']);
        $isLead = $membershipId !== null && $instructors->contains(fn (CourseInstructor $i) => $i->membership_id === $membershipId && $i->role === 'lead');

        return new ResourceScope(
            branchId: $this->branch_id,
            departmentId: $this->department_id,
            ownerMembershipId: $isLead ? $membershipId : $this->owner_membership_id,
            assignedMembershipIds: array_values($instructors->pluck('membership_id')->map(fn ($id): string => (string) $id)->all()),
        );
    }

    public function coverUrl(): ?string
    {
        return $this->cover_file_id === null ? null : route('course.cover', ['course' => $this->id], false);
    }
}
