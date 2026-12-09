<?php

namespace Tests\Feature\Isolation;

use App\Models\User;
use App\Modules\Billing\Models\Addon;
use App\Modules\Billing\Models\PlatformLedgerEntry;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\SaasInvoiceLine;
use App\Modules\Billing\Models\SaasPayment;
use App\Modules\Billing\Models\SaasWebhookEvent;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionAddon;
use App\Modules\Billing\Models\SubscriptionEvent;
use App\Modules\Billing\Services\BillingAdmin;
use App\Modules\Billing\Services\BillingPayments;
use App\Modules\Billing\Services\UsageMeter;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for every phase 6 tenant table: subscriptions, add-ons,
 * overrides, usage counters, events, M3een invoices, lines, payments,
 * webhook events and Bedaya's ledger rows. Row-level security hides other
 * academies' rows, composite keys refuse cross-academy references, every
 * academy address answers 404 for another academy's invoice, and a paid
 * webhook for one academy's invoice never touches another academy.
 */
class BillingIsolationTest extends TestCase
{
    use CreatesBilling, CreatesPayments, CreatesTenants, RefreshDatabase;

    private const array TABLES = [
        'subscriptions', 'subscription_addons', 'tenant_entitlement_overrides', 'usage_counters',
        'subscription_events', 'saas_invoices', 'saas_invoice_lines', 'saas_payments',
        'saas_webhook_events', 'platform_ledger_entries',
    ];

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, string> */
    private array $bIds;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();
        $this->configureBillingGateway();

        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');
        $this->bIds = $this->seedB();
    }

    public function test_the_new_tables_are_tenant_tables_with_forced_row_level_security(): void
    {
        foreach (self::TABLES as $table) {
            $row = DB::selectOne(<<<'SQL'
                SELECT c.relrowsecurity AS rls, c.relforcerowsecurity AS forced,
                       EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'tenant_isolation') AS policy
                FROM pg_class c WHERE c.relname = ?
            SQL, [$table]);

            $this->assertNotNull($row, "{$table} is missing.");
            $this->assertTrue($row->rls && $row->forced && $row->policy, "{$table} is not protected by row-level security.");
        }
    }

    public function test_row_level_security_hides_every_row_of_another_academy(): void
    {
        foreach (self::TABLES as $table) {
            $inB = $this->inTenant($this->b, fn () => DB::table($table)->count());
            $seenFromA = $this->inTenant($this->a, fn () => DB::table($table)->where('tenant_id', $this->b->id)->count());

            $this->assertGreaterThan(0, $inB, "The setup created no {$table} row in B.");
            $this->assertSame(0, $seenFromA, "{$table}: academy A can read B's rows.");
        }

        // Without an academy scope nothing is visible at all.
        $this->assertSame(0, DB::table('subscriptions')->count());
        $this->assertSame(0, DB::table('platform_ledger_entries')->count());
    }

    public function test_an_academy_cannot_write_rows_for_another_academy(): void
    {
        try {
            $this->inTenant($this->a, fn () => DB::table('tenant_entitlement_overrides')->insert([
                'id' => fake()->uuid(), 'tenant_id' => $this->b->id, 'key' => 'max_teachers', 'value' => 99, 'reason' => 'x', 'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->fail('A wrote an override into B.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('row-level security', $e->getMessage());
        }

        // Updating B's subscription from A touches nothing.
        $this->assertSame(0, $this->inTenant($this->a, fn () => DB::table('subscriptions')->where('tenant_id', $this->b->id)->update(['status' => 'cancelled'])));
        $this->assertSame(Subscription::ACTIVE, $this->subscriptionOf($this->b)->status);
    }

    public function test_composite_keys_refuse_every_cross_academy_reference(): void
    {
        $b = $this->bIds;
        $aSub = $this->subscriptionOf($this->a);
        $aInvoice = $this->inTenant($this->a, function () {
            $this->choosePlan($this->a, 'basic');

            return SaasInvoice::query()->sole();
        });
        $addon = Addon::query()->where('code', 'storage_100gb')->sole();

        $attempts = [
            'add-on on B subscription' => fn () => SubscriptionAddon::query()->create(['subscription_id' => $b['subscription'], 'addon_id' => $addon->id, 'quantity' => 1]),
            'event on B subscription' => fn () => SubscriptionEvent::query()->create(['subscription_id' => $b['subscription'], 'type' => 'x', 'occurred_at' => now()]),
            'invoice on B subscription' => fn () => SaasInvoice::query()->create(['subscription_id' => $b['subscription'], 'number' => 'X-1', 'purpose' => 'service', 'currency' => 'EGP', 'subtotal_minor' => 1, 'total_minor' => 1, 'due_at' => now()]),
            'line on B invoice' => fn () => SaasInvoiceLine::query()->create(['invoice_id' => $b['invoice'], 'kind' => 'service', 'description' => ['en' => 'x'], 'quantity' => 1, 'unit_minor' => 1, 'amount_minor' => 1]),
            'payment on B invoice' => fn () => SaasPayment::query()->create(['invoice_id' => $b['invoice'], 'method' => 'cash', 'reference' => 'r', 'amount_minor' => 1, 'currency' => 'EGP', 'confirmed_by' => 'manual', 'occurred_at' => now()]),
            'webhook event on B invoice' => fn () => SaasWebhookEvent::query()->create(['invoice_id' => $b['invoice'], 'provider' => 'paymob', 'event_id' => 'e1', 'payload' => []]),
            'ledger row on B invoice' => fn () => PlatformLedgerEntry::query()->create(['entry_type' => 'adjustment', 'revenue_type' => 'service', 'invoice_id' => $b['invoice'], 'amount_minor' => 1, 'currency' => 'EGP', 'occurred_at' => now()]),
            'ledger row for B payment' => fn () => PlatformLedgerEntry::query()->create(['entry_type' => 'adjustment', 'revenue_type' => 'service', 'invoice_id' => $aInvoice->id, 'payment_id' => $b['payment'], 'amount_minor' => 1, 'currency' => 'EGP', 'occurred_at' => now()]),
        ];

        $this->assertNotNull($aSub);
        foreach ($attempts as $what => $write) {
            try {
                $this->inTenant($this->a, $write);
                $this->fail("Accepted a cross-academy reference: {$what}.");
            } catch (QueryException $e) {
                $this->assertSame('23503', $e->getCode(), "{$what}: ".$e->getMessage());
            }
        }
    }

    public function test_every_academy_billing_address_answers_404_for_another_academys_invoice(): void
    {
        $owner = $this->ownerOf($this->a);
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'manage/billing/') || ! str_contains($uri, '{')) {
                continue;
            }

            $path = strtr($uri, ['{invoice}' => $this->bIds['invoice'], '{addon}' => fake()->uuid()]);
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->actingAs($owner)->call($method, $this->host($this->a, '/'.$path), ['quantity' => 1]);
                $this->assertSame(404, $response->status(), "{$method} /{$path} answered {$response->status()}.");
                $checked++;
            }
        }
        $this->assertGreaterThanOrEqual(4, $checked);

        // A's billing page lists none of B's invoices or history.
        $this->actingAs($owner)->get($this->host($this->a, '/manage/billing'))
            ->assertInertia(fn ($p) => $p->has('invoices', 0)->where('subscription.status', 'trialing'));
    }

    public function test_two_academies_may_record_the_same_receipt_number(): void
    {
        $staff = User::factory()->create()->id;
        $this->choosePlan($this->a, 'basic');
        $aInvoice = $this->latestInvoice($this->a);
        $bReference = $this->inTenant($this->b, fn () => SaasPayment::query()->value('reference'));

        $this->inTenant($this->a, fn () => app(BillingPayments::class)->recordManual(
            SaasInvoice::query()->findOrFail($aInvoice->id), 'bank_transfer', $bReference, $aInvoice->total_minor, now()->toImmutable(), $staff,
        ));

        $this->assertSame('paid', $this->latestInvoice($this->a)->status);
    }

    public function test_usage_counts_only_the_academys_own_records(): void
    {
        $this->inTenant($this->b, fn () => app(UsageMeter::class)->record('bandwidth_bytes', 5 * UsageMeter::GB));

        $this->assertSame(0, $this->inTenant($this->a, fn () => app(UsageMeter::class)->usage('bandwidth_gb')));
        $this->assertSame(5 * UsageMeter::GB + 1024, $this->inTenant($this->b, fn () => app(UsageMeter::class)->usage('bandwidth_gb')));
    }

    public function test_a_payment_for_one_academys_invoice_never_touches_another(): void
    {
        $this->choosePlan($this->a, 'basic');
        $aInvoice = $this->latestInvoice($this->a);
        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/billing/invoices/{$aInvoice->id}/pay"), [], ['X-Inertia' => 'true'])->assertStatus(409);
        $aInvoice = $this->latestInvoice($this->a);

        $this->billingCallback($this->billingTransaction($aInvoice, ['id' => 81000555]))->assertOk();

        $this->assertSame('paid', $this->latestInvoice($this->a)->status);
        $this->inTenant($this->b, function () {
            $this->assertSame(1, SaasPayment::query()->count());
            $this->assertSame(['seed'], SaasWebhookEvent::query()->pluck('event_id')->all());
        });

        // A transaction naming an unknown invoice number is accepted and ignored.
        $this->billingCallback($this->billingTransaction($aInvoice, ['id' => 81000556, 'order' => ['merchant_order_id' => 'M3-2026-999999']]))->assertOk();
        $this->inTenant($this->a, fn () => $this->assertSame(1, SaasWebhookEvent::query()->count()));
    }

    public function test_the_billing_command_keeps_each_academy_in_its_own_scope(): void
    {
        // A's trial is over; B is paid up.
        $this->travel(15)->days();
        $this->runBilling();

        $this->assertSame(Subscription::READ_ONLY, $this->subscriptionOf($this->a)->status);
        $this->assertSame(Subscription::ACTIVE, $this->subscriptionOf($this->b)->status);
        $this->inTenant($this->b, fn () => $this->assertSame(0, SubscriptionEvent::query()->where('type', 'trial_ended')->count()));
    }

    /** @return array<string, string> */
    private function seedB(): array
    {
        $this->choosePlan($this->b, 'basic');
        $invoice = $this->latestInvoice($this->b);
        $this->payByTransfer($this->b, $invoice);
        $staff = User::factory()->create()->id;

        return $this->inTenant($this->b, function () use ($staff, $invoice) {
            app(BillingAdmin::class)->setOverride('max_teachers', 9, 'Test', null, $staff);
            app(UsageMeter::class)->record('bandwidth_bytes', 1024);
            SubscriptionAddon::query()->create(['subscription_id' => Subscription::query()->value('id'), 'addon_id' => Addon::query()->where('code', 'storage_100gb')->value('id'), 'quantity' => 1]);
            SaasWebhookEvent::query()->create(['invoice_id' => $invoice->id, 'provider' => 'paymob', 'event_id' => 'seed', 'payload' => []]);

            return [
                'subscription' => Subscription::query()->value('id'),
                'invoice' => $invoice->id,
                'payment' => SaasPayment::query()->value('id'),
            ];
        });
    }
}
