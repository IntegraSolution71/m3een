<?php

namespace App\Modules\Courses\Services;

use App\Modules\Courses\Models\MediaAsset;
use App\Modules\Courses\Video\VideoProvider;
use App\Modules\Courses\Video\VideoStatus;

/**
 * Lesson videos: creating them at the provider, the browser's upload
 * ticket, status updates, and per-view playback links.
 */
class MediaService
{
    public function __construct(private readonly VideoProvider $provider) {}

    /**
     * @return array{asset: MediaAsset, upload: array{endpoint: string, headers: array<string, string>, expires_at: int}}
     */
    public function startUpload(string $title, ?string $uploadedBy): array
    {
        $created = $this->provider->create($title);

        $asset = MediaAsset::query()->create([
            'kind' => 'video',
            'provider' => $this->provider->name(),
            'provider_library_id' => $created['library_id'],
            'provider_asset_id' => $created['asset_id'],
            'title' => $title,
            'status' => MediaAsset::STATUS_UPLOADING,
            'uploaded_by' => $uploadedBy,
            'status_changed_at' => now(),
        ]);

        return ['asset' => $asset, 'upload' => $this->provider->uploadTicket($asset)];
    }

    /** Called by the browser when its upload finished; asks the provider. */
    public function refresh(MediaAsset $asset): MediaAsset
    {
        return $this->apply($asset, $this->provider->fetchStatus($asset));
    }

    public function apply(MediaAsset $asset, VideoStatus $status): MediaAsset
    {
        // A ready video stays ready even if a late "processing" event arrives.
        if ($asset->isReady() && $status->status === MediaAsset::STATUS_PROCESSING) {
            return $asset;
        }

        $asset->fill([
            'status' => $status->status,
            'duration_seconds' => $status->durationSeconds ?? $asset->duration_seconds,
            'size_bytes' => $status->sizeBytes ?? $asset->size_bytes,
        ]);

        if ($asset->isDirty('status')) {
            $asset->status_changed_at = now();
        }

        $asset->save();

        return $asset;
    }

    public function playbackUrl(MediaAsset $asset): ?string
    {
        return $asset->isReady()
            ? $this->provider->playbackUrl($asset, (int) config('m3een.video.playback_ttl_seconds'))
            : null;
    }

    public function provider(): VideoProvider
    {
        return $this->provider;
    }
}
