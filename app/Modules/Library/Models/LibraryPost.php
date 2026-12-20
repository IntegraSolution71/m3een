<?php

namespace App\Modules\Library\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An article or a resource in the academy's library.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $kind
 * @property string $slug
 * @property string $title
 * @property string|null $excerpt
 * @property string|null $body
 * @property string|null $category
 * @property string|null $cover_file_id
 * @property string $files_for
 * @property string $status
 * @property CarbonImmutable|null $published_at
 * @property string|null $author_membership_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class LibraryPost extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array KINDS = ['article', 'resource'];

    public const array FILES_FOR = ['everyone', 'members'];

    protected $fillable = [
        'kind', 'slug', 'title', 'excerpt', 'body', 'category', 'cover_file_id',
        'files_for', 'status', 'published_at', 'author_membership_id',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * @param  Builder<LibraryPost>  $query
     * @return Builder<LibraryPost>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'cover_file_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_membership_id');
    }

    /** @return HasMany<LibraryFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(LibraryFile::class, 'post_id')->orderBy('position')->orderBy('created_at');
    }
}
