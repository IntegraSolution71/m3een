<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\SaasWebhookEvent;
use App\Modules\Billing\Services\BillingGateway;
use App\Modules\Billing\Services\BillingPayments;
use App\Modules\Billing\Services\SubscriptionLifecycle;
use App\Modules\Payments\Gateways\GatewayEvent;
use App\Modules\Payments\Gateways\InvalidSignature;
use App\Modules\Payments\Gateways\PaymentStatus;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Bedaya's own gateway reports a payment for an M3een invoice.
 *
 * The signature is checked with Bedaya's webhook secret before anything is
 * read or stored; a bad one gets a 401 and nothing is kept. The invoice is
 * mapped to its academy by a SECURITY DEFINER function returning ids only,
 * and the event is stored and applied inside that academy's scope. A
 * repeated event changes nothing.
 */
class BillingWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, BillingGateway $gateway, BillingPayments $payments, DatabaseScope $scope): Response
    {
        if (! $gateway->isConfigured() || $provider !== $gateway->provider()) {
            return response('', 401);
        }

        $headers = collect($request->headers->all())->mapWithKeys(fn ($v, $k) => [strtolower((string) $k) => (string) ($v[0] ?? '')])->all();

        try {
            $event = $gateway->parseWebhook($request->getContent(), $headers, $request->query());
        } catch (InvalidSignature) {
            Log::warning('Billing webhook with an invalid signature.', ['provider' => $provider, 'ip' => $request->ip()]);

            return response('', 401);
        }

        if ($event === null || $event->kind !== GatewayEvent::PAYMENT) {
            return response('', 200);
        }

        $owner = DB::selectOne('SELECT tenant_id, invoice_id FROM m3een_saas_invoice_owner(?, ?, ?)', [$event->orderNumber, $provider, $event->gatewayRef]);
        if ($owner === null) {
            Log::notice('Billing webhook for an unknown invoice.', ['provider' => $provider, 'event' => $event->eventId]);

            return response('', 200);
        }

        $tenant = (new Tenant)->forceFill(['id' => $owner->tenant_id]);
        $tenant->exists = true;

        return $scope->run($tenant, function () use ($tenant, $owner, $provider, $event, $payments) {
            $tenant->refresh();
            $invoice = SaasInvoice::query()->whereKey($owner->invoice_id)->firstOrFail();

            try {
                $stored = DB::transaction(fn () => SaasWebhookEvent::query()->create([
                    'provider' => $provider,
                    'event_id' => $event->eventId,
                    'event_type' => $event->eventType,
                    'invoice_id' => $invoice->id,
                    'payload' => $event->payload,
                ]));
            } catch (UniqueConstraintViolationException) {
                return response('', 200);
            }

            try {
                if ($event->payment->status === PaymentStatus::PAID) {
                    $payments->recordGatewayPayment($invoice, $event->payment, 'webhook');
                    $stored->update(['status' => 'processed', 'processed_at' => now()]);
                } else {
                    $stored->update(['status' => 'ignored', 'processed_at' => now()]);
                    if ($event->payment->status === PaymentStatus::FAILED && $invoice->isOpen()) {
                        app(SubscriptionLifecycle::class)->notifyOwners('billing_payment_failed', ['number' => $invoice->number], $invoice);
                    }
                }
            } catch (Throwable $e) {
                report($e);
                $stored->update(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 500)]);
            }

            return response('', 200);
        });
    }
}
