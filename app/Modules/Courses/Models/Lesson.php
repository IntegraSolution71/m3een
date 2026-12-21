<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lesson. This part of phase 4 builds video, text and file lessons;
 * live and quiz lessons arrive with live sessions and examinations.
 * Text is plain text with line breaks, rendered as text, never HTML.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $course_id
 * @property string $section_id
 * @property string $title
 * @property string $type
 * @property string|null $body
 * @property string|null $embed_url
 * @property string|null $media_asset_id
 * @property string|null $file_id
 * @property int $position
 * @property bool $is_preview
 * @property int|null $drip_after_days
 * @property int|null $duration_seconds
 * @property string $status
 * @property string|null $transcript
 * @property string|null $transcript_status requested, ready or failed
 * @property string|null $transcript_language
 * @property CarbonImmutable|null $transcript_requested_at
 * @property string|null $summary
 * @property bool $summary_published
 * @property CarbonImmutable|null $summary_updated_at
 */
class Lesson extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    /** Types an academy can create today. */
    public const array TYPES = ['video', 'text', 'file', 'embed'];

    protected $fillable = [
        'course_id', 'section_id', 'title', 'type', 'body', 'media_asset_id', 'file_id', 'embed_url',
        'position', 'is_preview', 'drip_after_days', 'duration_seconds', 'status',
    ];

    protected $attributes = [
        'status' => 'draft',
        'is_preview' => false,
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_preview' => 'boolean',
            'drip_after_days' => 'integer',
            'duration_seconds' => 'integer',
            'transcript_requested_at' => 'immutable_datetime',
            'summary_published' => 'boolean',
            'summary_updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<CourseSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class);
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** @return HasMany<LessonResource, $this> */
    public function resources(): HasMany
    {
        return $this->hasMany(LessonResource::class)->orderBy('created_at');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }
}
