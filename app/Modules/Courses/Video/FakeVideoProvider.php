<?php

namespace App\Modules\Courses\Video;

use App\Modules\Courses\Models\MediaAsset;
use Illuminate\Support\Str;

/**
 * For local work and tests: no network. Uploads "finish" when the status
 * is fetched, and playback links point at a placeholder with a fake
 * signature so tests can see that a link was signed for the right video.
 */
class FakeVideoProvider implements VideoProvider
{
    public function name(): string
    {
        return 'fake';
    }

    public function create(string $title): array
    {
        return ['library_id' => 'fake', 'asset_id' => (string) Str::uuid()];
    }

    public function uploadTicket(MediaAsset $asset): array
    {
        $expires = now()->addSeconds((int) config('m3een.video.upload_ttl_seconds'))->getTimestamp();

        return [
            'endpoint' => 'https://video.invalid/tusupload',
            'headers' => [
                'AuthorizationSignature' => hash('sha256', 'fake'.$expires.$asset->provider_asset_id),
                'AuthorizationExpire' => (string) $expires,
                'VideoId' => $asset->provider_asset_id,
                'LibraryId' => 'fake',
            ],
            'expires_at' => $expires,
        ];
    }

    public function playbackUrl(MediaAsset $asset, int $ttlSeconds): string
    {
        $expires = now()->addSeconds($ttlSeconds)->getTimestamp();

        return 'https://video.invalid/embed/fake/'.$asset->provider_asset_id.'?'.http_build_query([
            'token' => hash('sha256', 'fake-token'.$asset->provider_asset_id.$expires),
            'expires' => $expires,
        ]);
    }

    public function fetchStatus(MediaAsset $asset): VideoStatus
    {
        return new VideoStatus(MediaAsset::STATUS_READY, $asset->duration_seconds ?? 600, $asset->size_bytes);
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        return hash_equals(hash_hmac('sha256', $rawBody, 'fake-webhook-key'), (string) ($headers['x-bunnystream-signature'] ?? ''));
    }

    public function parseWebhook(array $payload): ?array
    {
        if (isset($payload['VideoGuid']) && is_string($payload['VideoGuid']) && in_array($payload['Status'] ?? null, [9, 11], true)) {
            return ['asset_id' => $payload['VideoGuid'], 'status' => null, 'captions' => $payload['Status'] === 9 ? 'ready' : 'failed'];
        }

        return isset($payload['VideoGuid']) && is_string($payload['VideoGuid'])
            ? ['asset_id' => $payload['VideoGuid'], 'status' => new VideoStatus(($payload['Status'] ?? 0) === 3 ? MediaAsset::STATUS_READY : MediaAsset::STATUS_PROCESSING)]
            : null;
    }

    public function delete(MediaAsset $asset): void {}

    public function requestTranscript(MediaAsset $asset, string $language): void {}

    /** Fixed captions, so transcripts can be tried offline. */
    public function fetchCaptions(MediaAsset $asset, string $language): ?string
    {
        return "WEBVTT\n\n00:00:00.000 --> 00:00:04.000\nFake transcript line one.\n\n00:00:04.000 --> 00:00:08.000\nFake transcript line two.\n";
    }
}
