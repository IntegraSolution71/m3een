<?php

namespace Tests\Feature\Payments;

use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Connecting an academy's own gateway accounts: credentials encrypted and
 * never shown again, checked with the gateway on save, who may do it, and
 * switching off instead of deleting an account that has orders.
 */
class GatewayAccountTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    public function test_the_owner_connects_paymob_and_the_secrets_never_reach_the_browser_or_the_audit_log(): void
    {
        $this->fakePaymob();
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/payments/gateways/paymob'), [
                'mode' => 'test',
                'credentials' => ['secret_key' => 'egy_sk_test_SECRET', 'public_key' => 'egy_pk_test_PUBLIC', 'api_key' => 'API-KEY-SECRET', 'integration_ids' => '111, 222'],
                'webhook_secret' => 'HMAC-SECRET-VALUE',
                'is_enabled' => true,
            ])->assertRedirect()->assertSessionHas('status', 'gateway-connected');

        $account = $this->inTenant($a, fn () => GatewayAccount::query()->sole());
        $this->assertSame('active', $account->status);
        $this->assertSame('egy_sk_test_SECRET', $account->credential('secret_key'));

        // Encrypted at rest.
        $raw = $this->inTenant($a, fn () => DB::table('payment_gateway_accounts')->first());
        foreach (['egy_sk_test_SECRET', 'API-KEY-SECRET', 'HMAC-SECRET-VALUE'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $raw->credentials_enc.$raw->webhook_secret_enc);
        }
        $audit = $this->inTenant($a, fn () => DB::table('audit_logs')->where('entity_type', 'payment_gateway_accounts')->get()->toJson());
        $this->assertStringNotContainsString('SECRET', $audit);

        $page = $this->get($this->host($a, '/manage/payments/gateways'))->assertOk();
        $content = (string) $page->getContent();
        $this->assertStringNotContainsString('egy_sk_test_SECRET', $content);
        $this->assertStringNotContainsString('HMAC-SECRET-VALUE', $content);
        $page->assertInertia(fn ($p) => $p->component('manage/payments/gateways')
            ->where('providers.0.account.values.public_key', 'egy_pk_test_PUBLIC')
            ->where('providers.0.account.values.secret_key', null)
            ->where('providers.0.account.secrets_set.secret_key', true)
            ->where('providers.0.account.webhook_url', 'http://app.m3een.test/webhooks/payments/paymob/'.$account->id));

        // Saving again with empty secrets keeps them.
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/payments/gateways/paymob'), [
                'mode' => 'live',
                'credentials' => ['public_key' => 'egy_pk_live', 'integration_ids' => '333'],
            ])->assertSessionHas('status', 'gateway-connected');
        $account = $this->inTenant($a, fn () => GatewayAccount::query()->sole());
        $this->assertSame(['live', 'egy_sk_test_SECRET', '333', 'HMAC-SECRET-VALUE'], [$account->mode, $account->credential('secret_key'), $account->credential('integration_ids'), $account->webhook_secret_enc]);
    }

    public function test_credentials_the_gateway_refuses_are_kept_as_failed_with_its_reason(): void
    {
        Http::fake(['accept.paymob.com/api/auth/tokens' => Http::response(['detail' => 'Incorrect credentials'], 403)]);
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/payments/gateways/paymob'), [
                'mode' => 'test',
                'credentials' => ['secret_key' => 'x', 'public_key' => 'y', 'api_key' => 'wrong', 'integration_ids' => '1'],
                'webhook_secret' => 'h',
            ])->assertSessionHas('status', 'gateway-failed');

        $account = $this->inTenant($a, fn () => GatewayAccount::query()->sole());
        $this->assertSame('failed', $account->status);
        $this->assertStringContainsString('Paymob', (string) $account->last_error);
    }

    public function test_paymob_without_its_hmac_secret_is_not_activated(): void
    {
        $this->fakePaymob();
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/payments/gateways/paymob'), [
                'mode' => 'test',
                'credentials' => ['secret_key' => 'x', 'public_key' => 'y', 'api_key' => 'z', 'integration_ids' => '1'],
            ])->assertSessionHas('status', 'gateway-failed');
    }

    public function test_stripe_checks_the_key_and_its_mode(): void
    {
        Http::fake(['api.stripe.com/v1/balance' => Http::response(['object' => 'balance', 'livemode' => true])]);
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/payments/gateways/stripe'), [
                'mode' => 'test',
                'credentials' => ['secret_key' => 'sk_live_x'],
                'webhook_secret' => 'whsec_x',
            ])->assertSessionHas('status', 'gateway-failed');

        Http::assertSent(fn ($r) => $r->header('Authorization')[0] === 'Bearer sk_live_x');
    }

    public function test_only_gateways_manage_may_change_them_and_the_accountant_may_look(): void
    {
        $a = $this->academy('alpha');
        $this->gatewayAccount($a);

        foreach (['teacher', 'student', 'academy_admin', 'support_staff'] as $role) {
            $user = $this->member($a, $role);
            $this->actingAs($user)->get($this->host($a, '/manage/payments/gateways'))->assertForbidden();
            $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
                ->put($this->host($a, '/manage/payments/gateways/paymob'), ['mode' => 'test'])->assertForbidden();
        }

        $accountant = $this->member($a, 'accountant');
        $this->actingAs($accountant)->get($this->host($a, '/manage/payments/gateways'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('canManage', false));
        $this->actingAs($accountant)->post($this->host($a, '/manage/payments/gateways/paymob/check'))->assertForbidden();

        // Changing credentials needs the password again.
        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/payments/gateways/paymob'), ['mode' => 'test'])
            ->assertRedirect();
        $this->assertSame('test', $this->inTenant($a, fn () => GatewayAccount::query()->sole()->mode));
    }

    public function test_an_account_with_orders_is_switched_off_not_deleted(): void
    {
        $this->fakePaymob();
        $a = $this->academy('alpha');
        $account = $this->gatewayAccount($a);
        $this->course($a, ['slug' => 'c', 'price_minor' => 1000]);
        $this->buy($a, $this->member($a, 'student'), 'c')->assertStatus(409);

        $this->actingAs($this->ownerOf($a))->withSession(['auth.password_confirmed_at' => time()])
            ->delete($this->host($a, '/manage/payments/gateways/paymob'))->assertSessionHas('status', 'gateway-disabled');

        $this->inTenant($a, function () use ($account) {
            $this->assertFalse(GatewayAccount::query()->sole()->is_enabled);
            $this->assertSame($account->id, Order::query()->sole()->gateway_account_id);
        });

        $b = $this->academy('bravo');
        $this->gatewayAccount($b);
        $this->actingAs($this->ownerOf($b))->withSession(['auth.password_confirmed_at' => time()])
            ->delete($this->host($b, '/manage/payments/gateways/paymob'))->assertSessionHas('status', 'gateway-removed');
        $this->assertSame(0, $this->inTenant($b, fn () => GatewayAccount::query()->count()));
    }
}
