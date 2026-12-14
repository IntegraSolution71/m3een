<?php

namespace App\Modules\Branding\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Branding\Services\PageBlocks;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An editable page of the academy's public site (home, about, contact),
 * one row per language. Content is a list of typed blocks rendered as
 * plain text; no HTML from the editor ever reaches the page.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $slug
 * @property string $locale
 * @property string $title
 * @property list<array<string, mixed>> $blocks
 * @property string $status
 * @property Carbon|null $published_at
 */
class Page extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array SYSTEM_SLUGS = ['home', 'about', 'contact', 'terms', 'privacy'];

    public const array BLOCK_TYPES = PageBlocks::TYPES;

    protected $fillable = ['slug', 'locale', 'title', 'blocks', 'status', 'published_at'];

    protected $attributes = [
        'blocks' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * The published page for a slug, in the requested language if the
     * academy wrote one, otherwise in any language it did write.
     */
    public static function findPublished(string $slug, string $locale): ?self
    {
        return static::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
            ->orderBy('locale')
            ->first();
    }
}
