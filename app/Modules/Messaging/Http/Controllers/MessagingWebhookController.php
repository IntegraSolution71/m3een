<?php

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Messaging\Channels\ChannelRegistry;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Delivery statuses from Twilio and Meta for one academy's account, on
 * app.m3een.io at /webhooks/messaging/{twilio|whatsapp}/{account id}.
 *
 * As with Zoom, the account id is mapped to its academy by a SECURITY
 * DEFINER function that returns the academy id only; the signature is
 * checked with that account's own secret inside the academy's scope. An
 * unknown account and a bad signature get the same answer. A status only
 * moves forward (sent, delivered, read), never back.
 */
class MessagingWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, string $account, DatabaseScope $scope, ChannelRegistry $registry): Response
    {
        $tenantId = DB::selectOne('SELECT m3een_integration_owner(?, ?) AS tenant_id', [$account, $provider])?->tenant_id;
        if ($tenantId === null) {
            return response('', 401);
        }

        $tenant = (new Tenant)->forceFill(['id' => $tenantId]);
        $tenant->exists = true;

        return $scope->run($tenant, function () use ($request, $provider, $account, $registry) {
            $model = IntegrationAccount::query()->whereKey($account)->where('provider', $provider)->first();
            if ($model === null) {
                return response('', 401);
            }

            // Meta's subscription handshake: GET with the verify token we made.
            if ($request->isMethod('GET')) {
                $token = (string) ($model->credentials_enc['verify_token'] ?? '');
                $given = (string) $request->query('hub_verify_token', '');

                return $provider === 'whatsapp' && $request->query('hub_mode') === 'subscribe' && $token !== '' && hash_equals($token, $given)
                    ? response((string) $request->query('hub_challenge', ''), 200, ['Content-Type' => 'text/plain'])
                    : response('', 403);
            }

            $channel = $registry->forProvider($provider);
            if (! $channel->validWebhook($model, $request)) {
                Log::warning('Messaging webhook with an invalid signature.', ['provider' => $provider, 'account' => $account, 'ip' => $request->ip()]);

                return response('', 401);
            }

            foreach ($channel->statuses($request) as $messageId => [$status, $error]) {
                $delivery = MessageDelivery::query()
                    ->where('channel', $channel->channel())
                    ->where('provider_message_id', $messageId)
                    ->first();

                if ($delivery === null || MessageDelivery::RANK[$status] <= MessageDelivery::RANK[$delivery->status]) {
                    continue;
                }

                $delivery->forceFill([
                    'status' => $status,
                    'error' => $error ?? $delivery->error,
                    'delivered_at' => in_array($status, ['delivered', 'read'], true) ? ($delivery->delivered_at ?? now()) : $delivery->delivered_at,
                ])->save();
            }

            return response('', 200);
        });
    }
}
