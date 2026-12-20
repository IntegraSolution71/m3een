<?php

namespace App\Modules\Library\Models;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A download attached to a library post.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $post_id
 * @property string $file_id
 * @property string $title
 * @property int $position
 * @property int $downloads
 */
class LibraryFile extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['post_id', 'file_id', 'title', 'position', 'downloads'];

    /** @return BelongsTo<LibraryPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(LibraryPost::class, 'post_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
