<?php

namespace App\Modules\Live\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Live\Services\ZoomEvents;
use App\Modules\Live\Zoom\ZoomSignature;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Zoom's event webhook for one academy's Zoom app, on app.m3een.io at
 * /webhooks/zoom/{integration account id}.
 *
 * The id in the address is mapped to its academy by a SECURITY DEFINER
 * function that returns the academy id only. Everything else, reading
 * the account's secret token, checking the signature and applying the
 * event, happens inside that academy's scope. An unknown id and a bad
 * signature get the same answer.
 */
class ZoomWebhookController extends Controller
{
    public function __invoke(Request $request, string $integration, DatabaseScope $scope, ZoomEvents $events): Response|JsonResponse
    {
        $tenantId = DB::selectOne('SELECT m3een_integration_owner(?, ?) AS tenant_id', [$integration, 'zoom'])?->tenant_id;

        if ($tenantId === null) {
            return response('', 401);
        }

        $tenant = (new Tenant)->forceFill(['id' => $tenantId]);
        $tenant->exists = true;
        $raw = $request->getContent();

        return $scope->run($tenant, function () use ($tenant, $integration, $request, $raw, $events) {
            $tenant->refresh();
            $account = IntegrationAccount::query()->whereKey($integration)->first();
            $secret = (string) ($account->webhook_secret_enc ?? '');

            if (! ZoomSignature::valid($secret, $request->header('x-zm-request-timestamp'), $request->header('x-zm-signature'), $raw)) {
                Log::warning('Zoom webhook with an invalid signature.', ['integration' => $integration, 'ip' => $request->ip()]);

                return response('', 401);
            }

            $body = json_decode($raw, true);
            if (! is_array($body) || ! is_string($body['event'] ?? null)) {
                return response('', 204);
            }

            if ($body['event'] === 'endpoint.url_validation') {
                $plain = $body['payload']['plainToken'] ?? null;

                return is_string($plain) && $plain !== ''
                    ? response()->json(ZoomSignature::validationResponse($secret, $plain))
                    : response('', 422);
            }

            $events->apply($body['event'], (array) ($body['payload'] ?? []));

            return response('', 204);
        });
    }
}
