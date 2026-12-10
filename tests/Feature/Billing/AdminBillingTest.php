<?php

namespace Tests\Feature\Billing;

use App\Modules\Billing\Models\EntitlementOverride;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\PlatformLedgerEntry;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * admin.m3een.io billing: the plan catalogue, each academy's terms,
 * manual and enterprise subscriptions, invoices, payments and Bedaya's
 * revenue, each behind its staff permission.
 */
class AdminBillingTest extends TestCase
{
    use CreatesBilling, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->academy('alpha');
    }

    public function test_billing_pages_follow_staff_permissions(): void
    {
        $support = $this->staff('support');
        $finance = $this->staff('finance');
        $super = $this->staff('super_admin');

        foreach (['/billing/plans', '/billing/academies', '/billing/revenue', '/billing/academies/'.$this->a->id] as $path) {
            $this->actingAs($support)->get($this->admin($path))->assertForbidden();
            $this->actingAs($finance)->get($this->admin($path))->assertOk();
        }
        $this->actingAs($super)->get($this->admin('/billing/plans'))->assertOk()->assertInertia(fn ($p) => $p->where('canManage', true)->has('plans', 5));
        $this->actingAs($finance)->get($this->admin('/billing/plans'))->assertInertia(fn ($p) => $p->where('canManage', false));

        // An academy owner is not staff.
        $this->actingAs($this->ownerOf($this->a))->get($this->admin('/billing/plans'))->assertForbidden();
        // The shared navigation shows staff their billing permissions.
        $this->actingAs($finance)->get($this->admin('/billing/revenue'))->assertInertia(fn ($p) => $p->where('auth.platform', fn ($perms) => collect($perms)->contains('platform.billing.manage')));
    }

    public function test_the_super_admin_edits_prices_and_limits_and_the_next_invoice_uses_them(): void
    {
        $super = $this->staff('super_admin');
        $finance = $this->staff('finance');
        $basic = Plan::query()->where('code', 'basic')->sole();
        $payload = [
            'name' => ['ar' => 'أساسية', 'en' => 'Basic'],
            'tenant_type' => null,
            'is_public' => true,
            'is_custom' => false,
            'status' => 'active',
            'sort_order' => 20,
            'prices' => ['month' => 79900, 'year' => 799000],
            'entitlements' => ['max_published_courses' => 20, 'advanced_reports' => 1],
        ];

        $this->actingAs($finance)->put($this->admin('/billing/plans/'.$basic->id), $payload)->assertForbidden();
        $this->actingAs($super)->put($this->admin('/billing/plans/'.$basic->id), $payload)->assertSessionHasNoErrors();

        $this->assertSame(79900, $basic->refresh()->priceFor('month', 'EGP'));
        $this->assertSame(20, $basic->entitlementValues()['max_published_courses']);

        $this->choosePlan($this->a, 'basic');
        $this->assertSame(79900, $this->latestInvoice($this->a)->total_minor);

        // The trial plan cannot be archived.
        $trial = Plan::trial();
        $this->actingAs($super)->put($this->admin('/billing/plans/'.$trial->id), [...$payload, 'status' => 'archived'])->assertSessionHasErrors('status');
    }

    public function test_billing_rules_are_settings_not_code(): void
    {
        $super = $this->staff('super_admin');

        $this->actingAs($super)->put($this->admin('/billing/settings'), [
            'trial_days' => 30, 'grace_days' => 3, 'read_only_days' => 60,
            'renewal_notice_days' => 10, 'invoice_due_days' => 5, 'limit_warning_percent' => 90,
        ])->assertSessionHasNoErrors();

        $b = $this->academy('bravo');
        $this->assertSame(30, (int) round(now()->diffInDays($this->subscriptionOf($b)->trial_ends_at)));
    }

    public function test_an_enterprise_contract_with_a_negotiated_price_and_limits(): void
    {
        $super = $this->staff('super_admin');
        $finance = $this->staff('finance');
        $enterprise = Plan::query()->where('code', 'enterprise')->sole();
        $academy = $this->admin('/billing/academies/'.$this->a->id);

        $this->actingAs($super)->put($academy.'/terms', [
            'plan_id' => $enterprise->id,
            'kind' => 'enterprise',
            'interval' => 'year',
            'price_override_minor' => 12000000,
            'contract_reference' => 'BED-2026-07',
            'auto_renew' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($super)->post($academy.'/overrides', ['key' => 'max_active_students', 'value' => 20000, 'reason' => 'Contract annex A'])->assertSessionHasNoErrors();

        // Finance issues the contract invoice; the negotiated price applies.
        $this->actingAs($finance)->post($academy.'/invoices', [
            'purpose' => 'new_period', 'plan_id' => $enterprise->id, 'interval' => 'year', 'due_at' => now()->addDays(14)->toDateString(),
        ])->assertSessionHasNoErrors();
        $invoice = $this->latestInvoice($this->a);
        $this->assertSame(12000000, $invoice->total_minor);

        $this->actingAs($finance)->post($academy.'/invoices/'.$invoice->id.'/payments', [
            'method' => 'bank_transfer', 'reference' => 'CIB-998877', 'amount_minor' => 12000000, 'received_at' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $s = $this->subscriptionOf($this->a);
        $this->assertSame([Subscription::ACTIVE, 'enterprise', 'enterprise', 'year'], [$s->status, $s->kind, $s->plan->code, $s->interval]);
        $this->assertSame(20000, $this->inTenant($this->a, fn () => app(Entitlements::class)->limit('max_active_students')));

        // The owner cannot change an enterprise contract themselves.
        $this->choosePlan($this->a, 'basic')->assertSessionHasErrors('billing');
        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, '/manage/billing'))
            ->assertInertia(fn ($p) => $p->where('subscription.kind', 'enterprise')->where('subscription.contractReference', 'BED-2026-07'));
    }

    public function test_finance_issues_a_service_invoice_voids_invoices_and_records_refunds(): void
    {
        $finance = $this->staff('finance');
        $academy = $this->admin('/billing/academies/'.$this->a->id);

        $this->actingAs($finance)->post($academy.'/invoices', [
            'purpose' => 'service',
            'lines' => [['description' => 'Content migration', 'amount_minor' => 250000, 'quantity' => 1]],
            'due_at' => now()->addDays(7)->toDateString(),
        ])->assertSessionHasNoErrors();
        $service = $this->latestInvoice($this->a);
        $this->assertSame([SaasInvoice::SERVICE, 250000], [$service->purpose, $service->total_minor]);

        $this->actingAs($finance)->post($academy.'/invoices/'.$service->id.'/payments', [
            'method' => 'cash', 'reference' => 'R-1', 'amount_minor' => 250000, 'received_at' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($finance)->post($academy.'/invoices/'.$service->id.'/refunds', ['amount_minor' => 50000, 'memo' => 'Partial'])->assertSessionHasNoErrors();

        $this->inTenant($this->a, fn () => $this->assertSame(
            [['charge', 'service', 250000], ['refund', 'service', -50000]],
            PlatformLedgerEntry::query()->orderBy('occurred_at')->orderBy('entry_type')->get()->map(fn ($l) => [$l->entry_type, $l->revenue_type, $l->amount_minor])->all(),
        ));

        // A service invoice does not change the subscription.
        $this->assertSame(Subscription::TRIALING, $this->subscriptionOf($this->a)->status);

        $this->choosePlan($this->a, 'basic');
        $open = $this->latestInvoice($this->a);
        $this->actingAs($finance)->post($academy.'/invoices/'.$open->id.'/void', ['reason' => 'Duplicate'])->assertSessionHasNoErrors();
        $this->assertSame('void', $this->latestInvoice($this->a)->status);

        // Revenue shows Bedaya's ledger only.
        $this->actingAs($finance)->get($this->admin('/billing/revenue'))
            ->assertInertia(fn ($p) => $p->component('admin/billing/revenue')
                ->where('rows', fn ($rows) => collect($rows)->sum('amount') === 200000));
    }

    public function test_extending_a_trial_and_locking_an_academy(): void
    {
        $super = $this->staff('super_admin');
        $academy = $this->admin('/billing/academies/'.$this->a->id);
        $until = now()->addDays(40)->toDateString();

        $this->actingAs($super)->post($academy.'/trial', ['until' => $until])->assertSessionHasNoErrors();
        $this->assertSame($until, $this->subscriptionOf($this->a)->trial_ends_at->toDateString());

        $this->actingAs($super)->post($academy.'/lock', ['locked' => true, 'reason' => 'Chargeback dispute'])->assertSessionHasNoErrors();
        $s = $this->subscriptionOf($this->a);
        $this->assertTrue($s->isLocked());
        $this->assertSame([Subscription::SUSPENDED, 'suspended'], [$s->status, $this->tenantStatus($this->a)]);
        $this->choosePlan($this->a, 'basic')->assertSessionHasErrors('billing');

        // A locked subscription is not moved by the clock.
        $this->travel(60)->days();
        $this->runBilling();
        $this->assertSame(Subscription::SUSPENDED, $this->subscriptionOf($this->a)->status);

        // Unlocking returns it to what its dates call for: the trial is over.
        $this->actingAs($super)->post($academy.'/lock', ['locked' => false])->assertSessionHasNoErrors();
        $s = $this->subscriptionOf($this->a);
        $this->assertFalse($s->isLocked());
        $this->assertSame(Subscription::READ_ONLY, $s->status);
    }

    public function test_an_override_can_be_removed_and_an_unknown_academy_is_a_404(): void
    {
        $super = $this->staff('super_admin');
        $academy = $this->admin('/billing/academies/'.$this->a->id);

        $this->actingAs($super)->post($academy.'/overrides', ['key' => 'api_access', 'value' => 1, 'reason' => 'Pilot'])->assertSessionHasNoErrors();
        $override = $this->inTenant($this->a, fn () => EntitlementOverride::query()->sole());
        $this->actingAs($super)->delete($academy.'/overrides/'.$override->id)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inTenant($this->a, fn () => EntitlementOverride::query()->count()));

        $this->actingAs($super)->get($this->admin('/billing/academies/'.Str::uuid()))->assertNotFound();
        $this->actingAs($super)->get($this->admin('/billing/academies'))
            ->assertInertia(fn ($p) => $p->where('academies.0.slug', 'alpha')->where('academies.0.status', 'trialing'));
    }
}
