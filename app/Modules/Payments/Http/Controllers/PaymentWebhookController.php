<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\InvalidSignature;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Services\WebhookProcessor;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gateway webhooks for one academy's gateway account, on app.m3een.io at
 * /webhooks/payments/{provider}/{gateway account id}.
 *
 * The id is mapped to its academy by a SECURITY DEFINER function that
 * returns the academy id only. Everything else, reading the account's
 * secret, checking the signature, storing and applying the event, happens
 * inside that academy's scope. An unknown id and a bad signature get the
 * same 401, and an event with a bad signature is not stored.
 *
 * A valid event is stored first (unique per provider and event id), then
 * applied. If applying fails it is kept as failed and retried by the
 * reconcile command; the gateway still gets a 200, so it does not keep
 * resending an event M3een already has.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, string $account, DatabaseScope $scope, GatewayRegistry $gateways, WebhookProcessor $processor): Response
    {
        if (! $gateways->has($provider)) {
            return response('', 404);
        }

        $tenantId = DB::selectOne('SELECT m3een_payment_account_owner(?, ?) AS tenant_id', [$account, $provider])?->tenant_id;

        if ($tenantId === null) {
            return response('', 401);
        }

        $tenant = (new Tenant)->forceFill(['id' => $tenantId]);
        $tenant->exists = true;
        $raw = $request->getContent();
        $headers = collect($request->headers->all())->mapWithKeys(fn ($v, $k) => [strtolower((string) $k) => (string) ($v[0] ?? '')])->all();
        $query = $request->query();

        return $scope->run($tenant, function () use ($tenant, $account, $provider, $raw, $headers, $query, $gateways, $processor, $request) {
            $tenant->refresh();
            /** @var GatewayAccount $gatewayAccount */
            $gatewayAccount = GatewayAccount::query()->whereKey($account)->firstOrFail();

            try {
                $event = $gateways->get($provider)->parseWebhook($gatewayAccount, $raw, $headers, $query);
            } catch (InvalidSignature) {
                Log::warning('Payment webhook with an invalid signature.', ['provider' => $provider, 'account' => $account, 'ip' => $request->ip()]);

                return response('', 401);
            }

            if ($event === null) {
                return response('', 200);
            }

            [$stored, $new] = $processor->store($gatewayAccount, $event);

            if ($new || $stored->status === 'failed') {
                $processor->process($stored);
            }

            return response('', 200);
        });
    }
}
