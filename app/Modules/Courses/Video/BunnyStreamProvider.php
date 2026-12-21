<?php

namespace App\Modules\Courses\Video;

use App\Modules\Courses\Models\MediaAsset;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Bunny Stream.
 *
 * - Create:   POST {api}/library/{library}/videos {"title"} -> guid
 * - Upload:   TUS to {api}/tusupload with AuthorizationSignature =
 *             sha256(library_id + api_key + expiration + video_id)
 * - Playback: {embed}/{library}/{video}?token=sha256_hex(token_key + video_id + expires)&expires=<unix seconds>
 * - Webhook:  X-BunnyStream-Signature = hex(hmac_sha256(raw body, read-only API key)),
 *             version v1, algorithm hmac-sha256. Status 3 = finished,
 *             4 = first resolution done (playable), 5 = failed.
 *
 * Sources: https://bunny.net/docs/stream/tus-resumable-uploads,
 * https://bunny.net/docs/stream/token-authentication, https://bunny.net/docs/stream/webhooks
 *
 * One library serves all academies for now; every asset row carries its
 * academy, and a playback link is only signed after M3een's own access
 * check. A library per academy (for per-academy usage and DRM) is a later
 * option: the library id is already stored on each asset.
 */
class BunnyStreamProvider implements VideoProvider
{
    private const array READY = [3, 4];

    private const array FAILED = [5, 8];

    private const int CAPTIONS_GENERATED = 9;

    private const int CAPTIONS_FAILED = 11;

    public function name(): string
    {
        return 'bunny';
    }

    public function create(string $title): array
    {
        $response = $this->client()->post("/library/{$this->libraryId()}/videos", ['title' => $title]);

        if (! $response->successful() || ! is_string($guid = $response->json('guid'))) {
            throw new RuntimeException('Bunny Stream did not create the video (HTTP '.$response->status().').');
        }

        return ['library_id' => $this->libraryId(), 'asset_id' => $guid];
    }

    public function uploadTicket(MediaAsset $asset): array
    {
        $expires = now()->addSeconds((int) config('m3een.video.upload_ttl_seconds'))->getTimestamp();
        $library = $asset->provider_library_id ?? $this->libraryId();

        return [
            'endpoint' => rtrim((string) config('m3een.video.bunny.api_url'), '/').'/tusupload',
            'headers' => [
                'AuthorizationSignature' => hash('sha256', $library.$this->secret('api_key').$expires.$asset->provider_asset_id),
                'AuthorizationExpire' => (string) $expires,
                'VideoId' => $asset->provider_asset_id,
                'LibraryId' => $library,
            ],
            'expires_at' => $expires,
        ];
    }

    public function playbackUrl(MediaAsset $asset, int $ttlSeconds): string
    {
        $expires = now()->addSeconds($ttlSeconds)->getTimestamp();
        $library = $asset->provider_library_id ?? $this->libraryId();
        $token = hash('sha256', $this->secret('token_key').$asset->provider_asset_id.$expires);

        return sprintf(
            '%s/%s/%s?%s',
            rtrim((string) config('m3een.video.bunny.embed_url'), '/'),
            rawurlencode($library),
            rawurlencode($asset->provider_asset_id),
            http_build_query(['token' => $token, 'expires' => $expires, 'autoplay' => 'false', 'preload' => 'true']),
        );
    }

    public function fetchStatus(MediaAsset $asset): VideoStatus
    {
        $library = $asset->provider_library_id ?? $this->libraryId();
        $response = $this->client()->get("/library/{$library}/videos/{$asset->provider_asset_id}");

        if (! $response->successful()) {
            return new VideoStatus($asset->status, $asset->duration_seconds, $asset->size_bytes);
        }

        return new VideoStatus(
            $this->map((int) $response->json('status')) ?? MediaAsset::STATUS_PROCESSING,
            is_numeric($response->json('length')) ? (int) $response->json('length') : null,
            is_numeric($response->json('storageSize')) ? (int) $response->json('storageSize') : null,
        );
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        $key = config('m3een.video.bunny.webhook_key');
        $signature = $headers['x-bunnystream-signature'] ?? null;

        if (! is_string($key) || $key === '' || ! is_string($signature)) {
            return false;
        }

        if (($headers['x-bunnystream-signature-version'] ?? null) !== 'v1'
            || ($headers['x-bunnystream-signature-algorithm'] ?? null) !== 'hmac-sha256') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $key), strtolower($signature));
    }

    public function parseWebhook(array $payload): ?array
    {
        $guid = $payload['VideoGuid'] ?? null;
        $library = (string) ($payload['VideoLibraryId'] ?? '');

        if (! is_string($guid) || ($payload['IsLiveStreamWebhook'] ?? false) === true || $library !== (string) $this->libraryId()) {
            return null;
        }

        $code = (int) ($payload['Status'] ?? -1);
        if ($code === self::CAPTIONS_GENERATED || $code === self::CAPTIONS_FAILED) {
            return ['asset_id' => $guid, 'status' => null, 'captions' => $code === self::CAPTIONS_GENERATED ? 'ready' : 'failed'];
        }

        $status = $this->map($code);

        return $status === null ? null : ['asset_id' => $guid, 'status' => new VideoStatus($status)];
    }

    /** https://bunny.net/docs/api-reference/stream/manage-videos/transcribe-video */
    public function requestTranscript(MediaAsset $asset, string $language): void
    {
        $library = $asset->provider_library_id ?? $this->libraryId();
        $response = $this->client()->post("/library/{$library}/videos/{$asset->provider_asset_id}/transcribe", [
            'sourceLanguage' => $language,
            'targetLanguages' => [$language],
            'generateTitle' => false,
            'generateDescription' => false,
            'generateChapters' => false,
            'generateMoments' => false,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Bunny Stream did not queue the transcription (HTTP '.$response->status().').');
        }
    }

    /**
     * Captions are files in the library's storage, served by its pull zone:
     * https://{pull_zone}.b-cdn.net/{video_id}/captions/{language}.vtt
     * (https://bunny.net/docs/stream/storage-structure). Unverified with
     * token authentication on the pull zone.
     */
    public function fetchCaptions(MediaAsset $asset, string $language): ?string
    {
        $host = (string) config('m3een.video.bunny.cdn_host');
        if ($host === '') {
            return null;
        }

        $response = Http::timeout(20)->get(sprintf('https://%s/%s/captions/%s.vtt', $host, rawurlencode($asset->provider_asset_id), rawurlencode($language)));

        return $response->successful() && str_starts_with(ltrim($response->body(), "\u{FEFF} \n"), 'WEBVTT') ? $response->body() : null;
    }

    public function delete(MediaAsset $asset): void
    {
        $library = $asset->provider_library_id ?? $this->libraryId();
        $this->client()->delete("/library/{$library}/videos/{$asset->provider_asset_id}");
    }

    private function map(int $code): ?string
    {
        return match (true) {
            in_array($code, self::READY, true) => MediaAsset::STATUS_READY,
            in_array($code, self::FAILED, true) => MediaAsset::STATUS_FAILED,
            in_array($code, [0, 1, 2, 7], true) => MediaAsset::STATUS_PROCESSING,
            default => null,
        };
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('m3een.video.bunny.api_url'), '/'))
            ->withHeaders(['AccessKey' => $this->secret('api_key')])
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    private function libraryId(): string
    {
        return $this->secret('library_id');
    }

    private function secret(string $key): string
    {
        $value = config("m3een.video.bunny.{$key}");

        if (! is_scalar($value) || (string) $value === '') {
            throw new RuntimeException("Bunny Stream is not configured: m3een.video.bunny.{$key} is empty.");
        }

        return (string) $value;
    }
}
