<?php

namespace App\Modules\Files\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A file an academy uploaded. The bytes live on the files disk under
 * tenants/<tenant_id>/; the database refuses any other key.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $disk
 * @property string $storage_key
 * @property string $purpose
 * @property string|null $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string|null $uploaded_by
 * @property Carbon|null $created_at
 */
class StoredFile extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string PURPOSE_LOGO = 'logo';

    public const string PURPOSE_FAVICON = 'favicon';

    public const string PURPOSE_PAGE_IMAGE = 'page_image';

    protected $table = 'files';

    protected $fillable = ['disk', 'storage_key', 'purpose', 'original_name', 'mime', 'size_bytes', 'uploaded_by'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }
}
