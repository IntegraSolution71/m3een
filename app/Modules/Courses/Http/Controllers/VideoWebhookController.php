<?php

namespace App\Modules\Courses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Features\LessonTranscripts;
use App\Modules\Courses\Models\MediaAsset;
use App\Modules\Courses\Services\MediaService;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The video provider's processing webhook, on app.m3een.io.
 *
 * The signature is checked on the raw body first. The body names only the
 * provider's video id: a SECURITY DEFINER function maps it to the academy,
 * and the update runs inside that academy's scope. Replays are harmless
 * because the update is idempotent and "ready" never goes backwards.
 */
class VideoWebhookController extends Controller
{
    public function __invoke(Request $request, MediaService $media, DatabaseScope $scope): Response
    {
        $provider = $media->provider();
        $raw = $request->getContent();
        $headers = array_map(fn (array $values) => $values[0] ?? null, $request->headers->all());

        if (! $provider->verifyWebhook($raw, $headers)) {
            Log::warning('Video webhook with an invalid signature.', ['provider' => $provider->name(), 'ip' => $request->ip()]);

            return response('', 401);
        }

        $payload = json_decode($raw, true);
        $event = is_array($payload) ? $provider->parseWebhook($payload) : null;

        if ($event === null) {
            return response('', 204);
        }

        $owner = DB::selectOne('SELECT tenant_id, media_asset_id FROM m3een_media_asset_owner(?, ?)', [$provider->name(), $event['asset_id']]);

        if ($owner === null) {
            return response('', 204);
        }

        // The tenants table itself is under RLS, so the row is read inside the scope.
        $tenant = (new Tenant)->forceFill(['id' => $owner->tenant_id]);
        $tenant->exists = true;

        $scope->run($tenant, function () use ($tenant, $owner, $event, $media) {
            $tenant->refresh();
            $asset = MediaAsset::query()->whereKey($owner->media_asset_id)->firstOrFail();
            if (isset($event['captions'])) {
                app(LessonTranscripts::class)->captionsFinished($asset, $event['captions'] === 'ready');
            } elseif ($event['status'] !== null) {
                $media->apply($asset, $event['status']);
            }
        });

        return response('', 204);
    }
}
