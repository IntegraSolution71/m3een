<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Modules\Billing\Exceptions\BillingError;
use App\Modules\Billing\Models\PlatformLedgerEntry;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\SaasPayment;
use App\Modules\Billing\Models\SaasWebhookEvent;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\BillingPayments;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\WebhookEvent;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Bedaya collects M3een fees through its own merchant account. The
 * browser's return is never trusted, webhooks are signed and idempotent,
 * and Bedaya's ledger is separate from every academy's ledger.
 */
class BillingPaymentsTest extends TestCase
{
    use CreatesBilling, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();
        $this->configureBillingGateway();
        $this->a = $this->academy('alpha');
    }

    public function test_paying_online_uses_bedayas_account_not_the_academys(): void
    {
        // The academy has its own Paymob account for student sales.
        $this->gatewayAccount($this->a);
        $invoice = $this->openInvoice();

        $response = $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/billing/invoices/{$invoice->id}/pay"), [], ['X-Inertia' => 'true']);

        $response->assertStatus(409);
        $this->assertStringContainsString('publicKey=pk_bedaya', (string) $response->headers->get('X-Inertia-Location'));

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/intention/')
            && $r->header('Authorization')[0] === 'Token sk_bedaya'
            && $r['amount'] === 69900
            && $r['special_reference'] === $invoice->number
            && $r['payment_methods'] === [901]
            && $r['notification_url'] === 'http://app.m3een.test/webhooks/billing/paymob'
            && $r['redirection_url'] === "http://alpha.m3een.test/manage/billing/invoices/{$invoice->id}/return");
        Http::assertNotSent(fn (HttpRequest $r) => $r->hasHeader('Authorization') && $r->header('Authorization')[0] === 'Token sk_test');

        // Nothing was written to the academy's own payment tables.
        $this->inTenant($this->a, function () {
            $this->assertSame(0, Order::query()->count());
            $this->assertSame(1, GatewayAccount::query()->count());
        });
        $this->assertSame('paymob', $this->latestInvoice($this->a)->provider);
    }

    public function test_a_signed_webhook_pays_the_invoice_once_and_writes_bedayas_ledger_only(): void
    {
        $invoice = $this->startCheckout();
        $obj = $this->billingTransaction($invoice);

        $this->billingCallback($obj)->assertOk();
        $this->billingCallback($obj)->assertOk();
        $this->billingCallback($obj)->assertOk();

        $this->assertSame('paid', $this->latestInvoice($this->a)->status);
        $this->assertSame(Subscription::ACTIVE, $this->subscriptionOf($this->a)->status);
        $this->inTenant($this->a, function () {
            $payment = SaasPayment::query()->sole();
            $this->assertSame(['gateway', 'webhook', '81000001', 69900], [$payment->method, $payment->confirmed_by, $payment->reference, $payment->amount_minor]);
            $this->assertSame([['charge', 'subscription', 69900]], PlatformLedgerEntry::query()->get()->map(fn ($l) => [$l->entry_type, $l->revenue_type, $l->amount_minor])->all());
            $this->assertSame(1, SaasWebhookEvent::query()->count());
            // The academy's own ledger and webhook log are untouched.
            $this->assertSame(0, LedgerEntry::query()->count());
            $this->assertSame(0, WebhookEvent::query()->count());
        });
    }

    public function test_a_webhook_with_a_bad_signature_or_for_another_provider_is_refused(): void
    {
        $invoice = $this->startCheckout();

        $this->billingCallback($this->billingTransaction($invoice), 'the-academys-secret')->assertUnauthorized();
        $this->call('POST', $this->central('/webhooks/billing/stripe'), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertUnauthorized();

        $this->assertSame('open', $this->latestInvoice($this->a)->status);
        $this->inTenant($this->a, fn () => $this->assertSame(0, SaasWebhookEvent::query()->count()));
    }

    public function test_the_return_page_does_not_trust_the_address_and_asks_the_gateway(): void
    {
        $invoice = $this->startCheckout();
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)
            ->get($this->host($this->a, "/manage/billing/invoices/{$invoice->id}/return?success=true&hmac=forged"))
            ->assertRedirect("/manage/billing/invoices/{$invoice->id}");
        $this->assertSame('open', $this->latestInvoice($this->a)->status);

        $this->paymobInquiry = $this->billingTransaction($invoice, ['id' => 81000777]);
        $this->actingAs($owner)->get($this->host($this->a, "/manage/billing/invoices/{$invoice->id}/return"))->assertRedirect();

        $this->assertSame('paid', $this->latestInvoice($this->a)->status);
        $this->inTenant($this->a, fn () => $this->assertSame('query', SaasPayment::query()->sole()->confirmed_by));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/transaction_inquiry') && $r['merchant_order_id'] === $invoice->number);
    }

    public function test_the_billing_run_picks_up_a_payment_whose_webhook_never_came(): void
    {
        $invoice = $this->startCheckout();
        $this->paymobInquiry = $this->billingTransaction($invoice);

        $this->travel(15)->minutes();
        $this->runBilling();

        $this->assertSame('paid', $this->latestInvoice($this->a)->status);
        $this->assertSame(Subscription::ACTIVE, $this->subscriptionOf($this->a)->status);
    }

    public function test_an_underpayment_is_flagged_for_review_and_does_not_activate(): void
    {
        $invoice = $this->startCheckout();

        $this->billingCallback($this->billingTransaction($invoice, ['amount_cents' => 100]))->assertOk();

        $invoice = $this->latestInvoice($this->a);
        $this->assertSame(['open', 'amount_mismatch'], [$invoice->status, $invoice->review_reason]);
        $this->assertSame(Subscription::TRIALING, $this->subscriptionOf($this->a)->status);
    }

    public function test_a_failed_payment_keeps_the_invoice_open_and_tells_the_owner(): void
    {
        $invoice = $this->startCheckout();

        $this->billingCallback($this->billingTransaction($invoice, ['success' => false, 'id' => 81000002]))->assertOk();

        $this->assertSame('open', $this->latestInvoice($this->a)->status);
        $this->inTenant($this->a, fn () => $this->assertTrue(Notification::query()->where('type', 'billing_payment_failed')->exists()));
    }

    public function test_bedayas_ledger_is_append_only_and_payments_cannot_be_changed(): void
    {
        $invoice = $this->openInvoice();
        $this->payByTransfer($this->a, $invoice);

        $this->inTenant($this->a, function () {
            foreach ([
                fn () => DB::table('platform_ledger_entries')->update(['amount_minor' => 1]),
                fn () => DB::table('platform_ledger_entries')->delete(),
                fn () => DB::table('saas_payments')->update(['amount_minor' => 1]),
                fn () => DB::table('saas_invoices')->delete(),
            ] as $attempt) {
                try {
                    DB::transaction($attempt);
                    $this->fail('The change was allowed.');
                } catch (QueryException $e) {
                    $this->assertMatchesRegularExpression('/permission denied|append-only/i', $e->getMessage());
                }
            }
            $this->assertSame(69900, (int) PlatformLedgerEntry::query()->sum('amount_minor'));
        });
    }

    public function test_a_refund_is_a_negative_ledger_row_and_cannot_exceed_what_was_paid(): void
    {
        $invoice = $this->openInvoice();
        $this->payByTransfer($this->a, $invoice);
        $staff = User::factory()->create()->id;

        $this->inTenant($this->a, function () use ($invoice, $staff) {
            $payments = app(BillingPayments::class);
            $payments->recordRefund($invoice->refresh(), 20000, 'Goodwill', $staff);
            $this->assertSame(49900, (int) PlatformLedgerEntry::query()->sum('amount_minor'));

            $this->expectException(BillingError::class);
            $payments->recordRefund($invoice, 50000, 'Too much', $staff);
        });
    }

    public function test_the_same_bank_transfer_recorded_twice_counts_once(): void
    {
        $invoice = $this->openInvoice();
        $this->payByTransfer($this->a, $invoice);
        $this->payByTransfer($this->a, $invoice);

        $this->inTenant($this->a, fn () => $this->assertSame([1, 1], [SaasPayment::query()->count(), PlatformLedgerEntry::query()->count()]));
    }

    public function test_without_a_configured_gateway_the_owner_is_told_to_pay_by_transfer(): void
    {
        config(['m3een.billing.gateway.credentials' => [], 'm3een.billing.bank_transfer_instructions' => 'CIB 1234']);
        $invoice = $this->openInvoice();

        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, "/manage/billing/invoices/{$invoice->id}"))
            ->assertInertia(fn ($p) => $p->where('canPayOnline', false)->where('bankInstructions', 'CIB 1234'));
        $this->actingAs($this->ownerOf($this->a))->post($this->host($this->a, "/manage/billing/invoices/{$invoice->id}/pay"))
            ->assertSessionHasErrors('billing');
    }

    private function openInvoice(): SaasInvoice
    {
        $this->choosePlan($this->a, 'basic');

        return $this->latestInvoice($this->a);
    }

    private function startCheckout(): SaasInvoice
    {
        $invoice = $this->openInvoice();
        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/billing/invoices/{$invoice->id}/pay"), [], ['X-Inertia' => 'true'])
            ->assertStatus(409);

        return $this->latestInvoice($this->a);
    }
}
