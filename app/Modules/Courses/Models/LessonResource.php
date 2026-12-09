<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A downloadable file attached to a lesson (worksheet, slides, notes).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $lesson_id
 * @property string $file_id
 * @property string $title
 */
class LessonResource extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['lesson_id', 'file_id', 'title'];

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
