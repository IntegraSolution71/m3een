<?php

namespace App\Modules\Courses\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A video held by the video provider (Bunny Stream). M3een keeps the
 * provider's id and the processing status; the bytes never touch M3een's
 * servers, and playback links are signed per viewer and expire.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $kind
 * @property string $provider
 * @property string|null $provider_library_id
 * @property string $provider_asset_id
 * @property string $title
 * @property string $status
 * @property int|null $duration_seconds
 * @property int|null $size_bytes
 * @property string|null $uploaded_by
 * @property CarbonImmutable|null $status_changed_at
 */
class MediaAsset extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string STATUS_UPLOADING = 'uploading';

    public const string STATUS_PROCESSING = 'processing';

    public const string STATUS_READY = 'ready';

    public const string STATUS_FAILED = 'failed';

    protected $fillable = [
        'kind', 'provider', 'provider_library_id', 'provider_asset_id', 'title', 'status',
        'duration_seconds', 'size_bytes', 'uploaded_by', 'status_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'size_bytes' => 'integer',
            'status_changed_at' => 'datetime',
        ];
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY;
    }
}
