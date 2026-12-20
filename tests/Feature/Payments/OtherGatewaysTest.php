<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Payments\Gateways\FawryGateway;
use App\Modules\Payments\Gateways\StripeGateway;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\WebhookEvent;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Fawry, Stripe and PayPal adapters through the same order flow:
 * checkout, signature checks and confirmation. All gateways are faked;
 * Fawry's and PayPal's request details follow memory and must still be
 * checked against their sandboxes (see docs/phase-5-payments.md).
 */
class OtherGatewaysTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_fawry_checkout_and_its_signed_notification(): void
    {
        Http::fake(['atfawry.fawrystaging.com/fawrypay-api/api/payments/init' => Http::response('"https://atfawry.fawrystaging.com/atfawry/plugin/?ref=abc"')]);
        $a = $this->academy('alpha');
        $account = $this->gatewayAccount($a, 'fawry');
        $this->course($a, ['slug' => 'c', 'price_minor' => 25050]);
        $student = User::factory()->create();

        $this->buy($a, $student, 'c')->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://atfawry.fawrystaging.com/atfawry/plugin/?ref=abc');
        $order = $this->latestOrder($a);

        Http::assertSent(function (HttpRequest $r) use ($order) {
            $expected = hash('sha256', 'MERCHANT1'.$order->number.$order->student_membership_id.'http://alpha.m3een.test/orders/'.$order->id.'/return'.$order->id.'1'.'250.50'.'fawry-secure');

            // Fawry staging answers 406 to `Accept: application/json` on this call.
            return $r['merchantRefNum'] === $order->number && $r['chargeItems'][0]['price'] === '250.50' && $r['signature'] === $expected
                && $r->header('Accept') === ['*/*'];
        });

        $notification = [
            'requestId' => 'r1', 'fawryRefNumber' => '9990001', 'merchantRefNumber' => $order->number,
            'orderAmount' => 250.50, 'paymentAmount' => 250.50, 'fawryFees' => 5.00, 'orderStatus' => 'PAID',
            'paymentMethod' => 'PAYATFAWRY', 'paymentRefrenceNumber' => '123456', 'customerMail' => 'x@example.com',
        ];

        // Wrong key: refused.
        $forged = $notification + ['messageSignature' => FawryGateway::notificationSignature('wrong', $notification)];
        $this->postJson($this->central("/webhooks/payments/fawry/{$account->id}"), $forged)->assertUnauthorized();

        $signed = $notification + ['messageSignature' => FawryGateway::notificationSignature('fawry-secure', $notification)];
        $this->postJson($this->central("/webhooks/payments/fawry/{$account->id}"), $signed)->assertOk();

        $this->assertSame(Order::PAID, $this->latestOrder($a)->status);
        $this->inTenant($a, function () {
            $charge = PaymentTransaction::query()->sole();
            $this->assertSame(['9990001', 500, 25050], [$charge->gateway_ref, $charge->fee_minor, $charge->amount_minor]);
            $this->assertSame(1, Enrollment::query()->count());
            // The student's email is not kept in the stored event.
            $this->assertStringNotContainsString('x@example.com', json_encode(WebhookEvent::query()->sole()->payload));
        });
    }

    public function test_a_fawry_account_without_a_secure_key_accepts_no_notification(): void
    {
        $a = $this->academy('alpha');
        $account = $this->gatewayAccount($a, 'fawry', ['credentials_enc' => ['merchant_code' => 'MERCHANT1', 'secure_key' => '']]);

        $notification = [
            'fawryRefNumber' => '9990001', 'merchantRefNumber' => 'MXXXXXXXXX',
            'orderAmount' => 10, 'paymentAmount' => 10, 'orderStatus' => 'PAID',
            'paymentMethod' => 'PAYATFAWRY', 'paymentRefrenceNumber' => '1',
        ];

        // With an empty key the signature is computable by anyone.
        $forged = $notification + ['messageSignature' => FawryGateway::notificationSignature('', $notification)];
        $this->postJson($this->central("/webhooks/payments/fawry/{$account->id}"), $forged)->assertUnauthorized();
        $this->inTenant($a, fn () => $this->assertSame(0, WebhookEvent::query()->count()));
    }

    public function test_stripe_checkout_session_and_signed_events(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);
        $a = $this->academy('alpha');
        $account = $this->gatewayAccount($a, 'stripe');
        $this->course($a, ['slug' => 'c', 'price_minor' => 4900, 'currency' => 'USD']);

        $this->buy($a, User::factory()->create(), 'c')->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_test_1');
        $order = $this->latestOrder($a);
        Http::assertSent(fn (HttpRequest $r) => $r['client_reference_id'] === $order->number && $r['line_items'][0]['price_data']['unit_amount'] === 4900 && $r['line_items'][0]['price_data']['currency'] === 'usd');

        $event = (string) json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_1', 'client_reference_id' => $order->number, 'payment_status' => 'paid', 'status' => 'complete',
            'amount_total' => 4900, 'currency' => 'usd', 'payment_intent' => 'pi_1', 'customer_details' => ['email' => 'secret@example.com'],
        ]]]);
        $url = $this->central("/webhooks/payments/stripe/{$account->id}");

        // Wrong secret, and a correctly signed but old event, are refused.
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => StripeGateway::sign('whsec_other', $event)], $event)->assertUnauthorized();
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => StripeGateway::sign('whsec_test', $event, time() - 600)], $event)->assertUnauthorized();
        $this->assertSame(Order::PENDING, $this->latestOrder($a)->status);

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => StripeGateway::sign('whsec_test', $event)], $event)->assertOk();

        $this->assertSame(Order::PAID, $this->latestOrder($a)->status);
        $this->inTenant($a, function () {
            $this->assertSame('pi_1', PaymentTransaction::query()->sole()->gateway_ref);
            $this->assertStringNotContainsString('secret@example.com', json_encode(WebhookEvent::query()->sole()->payload));
        });
    }

    public function test_paypal_events_are_verified_with_paypal_and_the_approved_order_is_captured_server_side(): void
    {
        $verification = 'FAILURE';
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'pp-token']),
            'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'PPORDER1', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PPORDER1']]]),
            'api-m.sandbox.paypal.com/v2/checkout/orders/PPORDER1' => Http::response(['id' => 'PPORDER1', 'status' => 'APPROVED']),
            'api-m.sandbox.paypal.com/v2/checkout/orders/PPORDER1/capture' => Http::response(['id' => 'PPORDER1', 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [[
                'id' => 'CAPTURE1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'USD', 'value' => '49.00'],
                'seller_receivable_breakdown' => ['paypal_fee' => ['currency_code' => 'USD', 'value' => '2.00']],
            ]]]]]]),
            'api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => function () use (&$verification) {
                return Http::response(['verification_status' => $verification]);
            },
        ]);
        $a = $this->academy('alpha');
        $account = $this->gatewayAccount($a, 'paypal');
        $this->course($a, ['slug' => 'c', 'price_minor' => 4900, 'currency' => 'USD']);
        $student = User::factory()->create();

        $this->buy($a, $student, 'c')->assertHeader('X-Inertia-Location', 'https://www.sandbox.paypal.com/checkoutnow?token=PPORDER1');
        $order = $this->latestOrder($a);

        // PayPal says the signature is not valid: refused.
        $event = ['id' => 'WH-EVT-1', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['id' => 'CAPTURE1', 'status' => 'COMPLETED', 'custom_id' => $order->number, 'amount' => ['currency_code' => 'USD', 'value' => '49.00']]];
        $this->postJson($this->central("/webhooks/payments/paypal/{$account->id}"), $event, ['PAYPAL-TRANSMISSION-ID' => 't1'])->assertUnauthorized();

        // The student comes back: M3een captures the approved order itself.
        $this->actingAs($student)->get($this->host($a, '/orders/'.$order->id.'/return'))->assertRedirect();
        $this->assertSame(Order::PAID, $this->latestOrder($a)->status);
        $this->inTenant($a, fn () => $this->assertSame([200, 'CAPTURE1'], [PaymentTransaction::query()->sole()->fee_minor, PaymentTransaction::query()->sole()->gateway_ref]));

        // The verified webhook for the same capture adds nothing.
        $verification = 'SUCCESS';
        $this->postJson($this->central("/webhooks/payments/paypal/{$account->id}"), $event, ['PAYPAL-TRANSMISSION-ID' => 't1'])->assertOk();
        $this->inTenant($a, fn () => $this->assertSame(1, PaymentTransaction::query()->count()));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/verify-webhook-signature') && $r['webhook_id'] === 'WH-1' && $r['transmission_id'] === 't1');
    }
}
