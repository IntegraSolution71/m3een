<?php

namespace Tests\Feature\Isolation;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\OrderItem;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\ReconciliationIssue;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Models\WebhookEvent;
use App\Modules\Payments\Services\PaymentRecorder;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for every phase 5 table: gateway accounts, orders,
 * order items, transactions, refunds, webhook events, reconciliation
 * issues and the academy ledger. Row-level security hides other
 * academies' rows, composite keys refuse cross-academy references, every
 * address answers 404 for another academy's ids, and one academy's
 * gateway cannot confirm or refund another academy's orders.
 */
class PaymentIsolationTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private const array TABLES = [
        'payment_gateway_accounts', 'orders', 'order_items', 'payment_transactions',
        'refunds', 'payment_webhook_events', 'payment_reconciliation_issues', 'academy_ledger_entries',
    ];

    private Tenant $a;

    private Tenant $b;

    private GatewayAccount $paymobA;

    private Course $courseA;

    /** @var array<string, string> ids of academy B's records */
    private array $bIds;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();

        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');
        $this->paymobA = $this->gatewayAccount($this->a);
        $this->courseA = $this->course($this->a, ['slug' => 'a-course', 'price_minor' => 10000, 'currency' => 'EGP'], 1);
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
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, DB::table('academy_ledger_entries')->count());
    }

    public function test_composite_keys_refuse_every_cross_academy_reference(): void
    {
        $b = $this->bIds;
        $course = $this->courseA;
        $account = $this->paymobA;
        $aOrder = $this->inTenant($this->a, fn () => $this->order($this->membershipOf($this->a, $this->ownerOf($this->a))->id, $account->id));
        $order = fn (array $extra) => fn () => $this->order($extra['student'] ?? $aOrder->student_membership_id, $extra['account'] ?? $account->id, $extra['branch'] ?? null);

        $attempts = [
            'order for B student' => $order(['student' => $b['member']]),
            'order paid to B gateway account' => $order(['account' => $b['account']]),
            'order in B branch' => $order(['branch' => $b['branch']]),
            'item in B order' => fn () => OrderItem::query()->create(['order_id' => $b['order'], 'item_type' => 'course', 'course_id' => $course->id, 'title' => 'x', 'unit_price_minor' => 1, 'total_minor' => 1]),
            'item for B course' => fn () => OrderItem::query()->create(['order_id' => $aOrder->id, 'item_type' => 'course', 'course_id' => $b['course'], 'title' => 'x', 'unit_price_minor' => 1, 'total_minor' => 1]),
            'transaction for B order' => fn () => PaymentTransaction::query()->create(['order_id' => $b['order'], 'provider' => 'paymob', 'type' => 'charge', 'gateway_ref' => 'x1', 'amount_minor' => 1, 'currency' => 'EGP', 'status' => 'succeeded', 'confirmed_by' => 'query', 'occurred_at' => now()]),
            'transaction on B account' => fn () => PaymentTransaction::query()->create(['order_id' => $aOrder->id, 'gateway_account_id' => $b['account'], 'provider' => 'paymob', 'type' => 'charge', 'gateway_ref' => 'x2', 'amount_minor' => 1, 'currency' => 'EGP', 'status' => 'succeeded', 'confirmed_by' => 'query', 'occurred_at' => now()]),
            'transaction for B refund' => fn () => PaymentTransaction::query()->create(['order_id' => $aOrder->id, 'refund_id' => $b['refund'], 'provider' => 'paymob', 'type' => 'refund', 'gateway_ref' => 'x3', 'amount_minor' => 1, 'currency' => 'EGP', 'status' => 'succeeded', 'confirmed_by' => 'api', 'occurred_at' => now()]),
            'refund of B order' => fn () => Refund::query()->create(['order_id' => $b['order'], 'amount_minor' => 1, 'currency' => 'EGP', 'reason' => 'x']),
            'refund requested by B member' => fn () => Refund::query()->create(['order_id' => $aOrder->id, 'amount_minor' => 1, 'currency' => 'EGP', 'reason' => 'x', 'requested_by' => $b['member']]),
            'webhook event for B account' => fn () => WebhookEvent::query()->create(['gateway_account_id' => $b['account'], 'provider' => 'paymob', 'event_id' => 'e1', 'payload' => []]),
            'webhook event for B order' => fn () => WebhookEvent::query()->create(['order_id' => $b['order'], 'provider' => 'paymob', 'event_id' => 'e2', 'payload' => []]),
            'issue on B order' => fn () => ReconciliationIssue::query()->create(['order_id' => $b['order'], 'kind' => 'amount_mismatch', 'detected_at' => now()]),
            'ledger row for B order' => fn () => LedgerEntry::query()->create(['entry_type' => 'adjustment', 'order_id' => $b['order'], 'amount_minor' => 1, 'currency' => 'EGP', 'occurred_at' => now()]),
            'ledger row for B transaction' => fn () => LedgerEntry::query()->create(['entry_type' => 'sale', 'transaction_id' => $b['transaction'], 'amount_minor' => 1, 'currency' => 'EGP', 'occurred_at' => now()]),
            'gateway connected by B member' => fn () => GatewayAccount::query()->create(['provider' => 'stripe', 'credentials_enc' => ['secret_key' => 'x'], 'connected_by' => $b['member']]),
            'enrollment from B order' => fn () => Enrollment::query()->create(['student_membership_id' => $aOrder->student_membership_id, 'course_id' => $course->id, 'source' => 'order', 'order_id' => $b['order'], 'status' => 'active', 'starts_at' => now()]),
        ];

        foreach ($attempts as $what => $write) {
            try {
                $this->inTenant($this->a, $write);
                $this->fail("Accepted a cross-academy reference: {$what}.");
            } catch (QueryException $e) {
                $this->assertSame('23503', $e->getCode(), "{$what}: ".$e->getMessage());
            }
        }
    }

    public function test_every_new_address_answers_404_for_another_academys_ids(): void
    {
        $this->onPlan($this->a, 'professional');
        $owner = $this->ownerOf($this->a);
        $b = $this->bIds;
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (! preg_match('#^(manage/)?(orders|refunds|payment-issues)/\{#', $uri)) {
                continue;
            }

            $path = strtr($uri, ['{order}' => $b['order'], '{refund}' => $b['refund'], '{issue}' => $b['issue']]);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->actingAs($owner)->call($method, $this->host($this->a, '/'.$path), ['amount' => '1', 'reason' => 'abcdef', 'note' => 'abcdef']);
                $this->assertSame(404, $response->status(), "{$method} /{$path} answered {$response->status()} for another academy's record.");
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(12, $checked);

        // Lists and reports in A show none of B's money.
        $this->get($this->host($this->a, '/manage/orders'))->assertOk()->assertInertia(fn ($p) => $p->has('orders', 0)->where('openRefunds', 0)->where('openIssues', 0));
        $this->get($this->host($this->a, '/manage/payments/reports'))->assertOk()->assertInertia(fn ($p) => $p->has('totals', 0)->has('refundRequests', 0)->has('issues', 0));
        $csv = $this->get($this->host($this->a, '/manage/payments/export'))->streamedContent();
        $this->assertSame(1, substr_count(trim($csv), "\n") + 1, 'The export carries rows from another academy.');
    }

    public function test_one_academys_gateway_cannot_confirm_or_refund_another_academys_orders(): void
    {
        $bOrder = $this->inTenant($this->b, fn () => Order::query()->whereKey($this->bIds['pending_order'])->firstOrFail());

        // A's own Paymob account, correctly signed, names B's pending order.
        $this->paymobCallback($this->paymobA, $this->paymobTransaction($bOrder, ['id' => 71000001]))->assertOk();
        $this->paymobCallback($this->paymobA, $this->paymobTransaction($bOrder, ['id' => 71000002, 'is_refund' => true]))->assertOk();

        $this->inTenant($this->b, function () {
            $this->assertSame(Order::PENDING, Order::query()->whereKey($this->bIds['pending_order'])->value('status'));
            $this->assertSame(Order::PAID, Order::query()->whereKey($this->bIds['order'])->value('status'));
            $this->assertSame(1, PaymentTransaction::query()->count());
            $this->assertSame(0, ReconciliationIssue::query()->where('kind', 'refund_mismatch')->count());
        });
        $this->inTenant($this->a, function () {
            $this->assertSame(0, Order::query()->count());
            $this->assertSame(['ignored', 'ignored'], WebhookEvent::query()->pluck('status')->all());
        });

        // B's account address signed with A's secret is refused and not stored.
        $this->paymobCallback(GatewayAccount::make()->forceFill(['id' => $this->bIds['account']]), $this->paymobTransaction($bOrder), 'not-b-secret')->assertUnauthorized();
        $this->assertSame(1, $this->inTenant($this->b, fn () => WebhookEvent::query()->count()));

        // An account id that belongs to no academy, or a provider that does not match it.
        $this->call('POST', $this->central('/webhooks/payments/paymob/'.fake()->uuid()), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertUnauthorized();
        $this->call('POST', $this->central("/webhooks/payments/stripe/{$this->bIds['account']}"), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertUnauthorized();

        // The webhook only exists on app.m3een.io, not on an academy's host.
        $this->call('POST', $this->host($this->a, "/webhooks/payments/paymob/{$this->paymobA->id}"), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertNotFound();
    }

    public function test_the_reconcile_command_keeps_each_academy_in_its_own_scope(): void
    {
        // A pending order in A whose gateway says it is paid; B's pending order
        // must not be touched by A's gateway answer.
        $student = User::factory()->create();
        $this->buy($this->a, $student, 'a-course')->assertStatus(409);
        $aOrder = $this->latestOrder($this->a);
        $this->paymobInquiry = $this->paymobTransaction($aOrder);

        $this->travel(15)->minutes();
        $this->artisan('m3een:payments-reconcile')->assertSuccessful();

        $this->assertSame(Order::PAID, $this->latestOrder($this->a)->status);
        $this->inTenant($this->b, function () {
            // B's order number differs, so the amount/number check flags nothing
            // and B's order is not paid by A's answer.
            $this->assertNotSame(Order::PAID, Order::query()->whereKey($this->bIds['pending_order'])->value('status'));
        });
    }

    private function order(string $studentId, ?string $accountId, ?string $branchId = null): Order
    {
        return Order::query()->create([
            'number' => 'M'.strtoupper(substr(md5(uniqid()), 0, 9)),
            'student_membership_id' => $studentId,
            'branch_id' => $branchId,
            'subtotal_minor' => 100, 'total_minor' => 100, 'currency' => 'EGP',
            'gateway_account_id' => $accountId, 'provider' => 'paymob', 'mode' => 'test',
        ]);
    }

    /** @return array<string, string> */
    private function seedB(): array
    {
        $b = $this->b;
        $course = $this->course($b, ['slug' => 'b-course', 'price_minor' => 20000, 'currency' => 'EGP'], 1);
        $this->course($b, ['slug' => 'b-other', 'price_minor' => 30000, 'currency' => 'EGP'], 1);
        $account = $this->gatewayAccount($b);
        $student = User::factory()->create();

        // A paid order through B's own Paymob, a refund request and an issue.
        $this->buy($b, $student, 'b-course')->assertStatus(409);
        $paid = $this->latestOrder($b);
        $this->paymobCallback($account, $this->paymobTransaction($paid, ['id' => 72000001]))->assertOk();
        $this->actingAs($student)->post($this->host($b, "/orders/{$paid->id}/refund"), ['reason' => 'طلب استرداد'])->assertRedirect();

        // A second, still pending order.
        $this->buy($b, $student, 'b-other')->assertStatus(409);
        $pending = $this->inTenant($b, fn () => Order::query()->where('status', Order::PENDING)->sole());

        return $this->inTenant($b, function () use ($course, $account, $paid, $pending, $student) {
            app(PaymentRecorder::class)->issue($paid->fresh(), 'amount_mismatch', '20000', '19000', '72000001');

            return [
                'member' => $this->membershipOf($this->b, $student)->id,
                'branch' => DB::table('branches')->value('id') ?? $this->branch($this->b)->id,
                'course' => $course->id,
                'account' => $account->id,
                'order' => $paid->id,
                'pending_order' => $pending->id,
                'transaction' => PaymentTransaction::query()->sole()->id,
                'refund' => Refund::query()->sole()->id,
                'issue' => ReconciliationIssue::query()->sole()->id,
            ];
        });
    }
}
