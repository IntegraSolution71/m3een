<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\BillingPayments;
use App\Modules\Payments\Gateways\PaymobGateway;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * M3een's own billing in tests: Bedaya's (faked) Paymob account, staff
 * members, and quick reads of an academy's subscription and invoices.
 * Needs CreatesTenants and CreatesPayments.
 */
trait CreatesBilling
{
    protected const string BILLING_HMAC = 'bedaya-billing-hmac';

    /** Bedaya's merchant account for M3een fees (never an academy's). */
    protected function configureBillingGateway(): void
    {
        config([
            'm3een.billing.gateway.provider' => 'paymob',
            'm3een.billing.gateway.mode' => 'test',
            'm3een.billing.gateway.credentials' => ['secret_key' => 'sk_bedaya', 'public_key' => 'pk_bedaya', 'api_key' => 'api_bedaya', 'integration_ids' => '901'],
            'm3een.billing.gateway.webhook_secret' => self::BILLING_HMAC,
        ]);
    }

    protected function subscriptionOf(Tenant $tenant): Subscription
    {
        return $this->inTenant($tenant, fn () => Subscription::query()->with('plan')->sole());
    }

    /** tenants.status, read inside the academy's scope. */
    protected function tenantStatus(Tenant $tenant): string
    {
        return $this->inTenant($tenant, fn () => Tenant::query()->whereKey($tenant->id)->value('status'));
    }

    protected function latestInvoice(Tenant $tenant): SaasInvoice
    {
        return $this->inTenant($tenant, fn () => SaasInvoice::query()->orderByDesc('created_at')->orderByDesc('number')->firstOrFail());
    }

    protected function planId(string $code): string
    {
        return Plan::query()->where('code', $code)->value('id');
    }

    /** The owner picks a plan on /manage/billing. */
    protected function choosePlan(Tenant $tenant, string $code, string $interval = 'month'): TestResponse
    {
        return $this->actingAs($this->ownerOf($tenant))
            ->post($this->host($tenant, '/manage/billing/plan'), ['plan_id' => $this->planId($code), 'interval' => $interval]);
    }

    /** Bedaya's finance team records a bank transfer for the invoice. */
    protected function payByTransfer(Tenant $tenant, SaasInvoice $invoice, ?int $amount = null): void
    {
        $this->inTenant($tenant, fn () => app(BillingPayments::class)->recordManual(
            SaasInvoice::query()->findOrFail($invoice->id),
            'bank_transfer',
            'TRX-'.$invoice->number,
            $amount ?? $invoice->total_minor,
            CarbonImmutable::now(),
            User::factory()->create()->id,
        ));
    }

    protected function runBilling(): void
    {
        Artisan::call('m3een:billing-run');
    }

    /** @param  array<string, mixed>  $obj */
    protected function billingCallback(array $obj, ?string $secret = null): TestResponse
    {
        $body = (string) json_encode(['type' => 'TRANSACTION', 'obj' => $obj]);
        $hmac = PaymobGateway::hmacFor($secret ?? self::BILLING_HMAC, $obj);

        return $this->call('POST', $this->central("/webhooks/billing/paymob?hmac={$hmac}"), [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    }

    /**
     * A Paymob transaction for an M3een invoice.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function billingTransaction(SaasInvoice $invoice, array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => 81000001,
            'amount_cents' => $invoice->total_minor,
            'created_at' => '2026-12-09T20:00:00.000000',
            'currency' => $invoice->currency,
            'error_occured' => false,
            'has_parent_transaction' => false,
            'integration_id' => 901,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => 5151, 'merchant_order_id' => $invoice->number],
            'owner' => 9001,
            'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ], $overrides);
    }

    /**
     * A Bedaya staff member, written the way `m3een:staff` writes them
     * (the app role cannot), and removed afterwards.
     */
    protected function staff(string $role): User
    {
        $user = User::factory()->withTwoFactor()->make();
        $user->id = $user->newUniqueId();

        DB::connection('migrator')->table('users')->insert([...$user->getAttributes(), 'created_at' => now(), 'updated_at' => now()]);
        Artisan::call('m3een:staff', ['email' => $user->email, 'role' => $role]);

        $this->beforeApplicationDestroyed(function () use ($user) {
            DB::connection('migrator')->table('platform_staff')->where('user_id', $user->id)->delete();
            DB::connection('migrator')->table('users')->where('id', $user->id)->delete();
            DB::connection('migrator')->disconnect();
        });

        return $user;
    }
}
