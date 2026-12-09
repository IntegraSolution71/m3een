<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\PaymobGateway;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\ReconciliationIssue;
use App\Modules\Payments\Models\WebhookEvent;
use App\Modules\Payments\Services\WebhookProcessor;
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
 * The reconciliation command (missed webhooks, expiry, retries, checking
 * paid orders against the gateway), the append-only academy ledger, and
 * the payment report and its CSV export.
 */
class ReconcileAndReportTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private GatewayAccount $paymob;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();

        $this->a = $this->academy('alpha');
        $this->paymob = $this->gatewayAccount($this->a);
        $this->course($this->a, ['slug' => 'algebra', 'title' => '=HYPERLINK("x")', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->student = User::factory()->create();
    }

    public function test_a_missed_webhook_is_caught_by_asking_the_gateway(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);
        $this->paymobInquiry = $this->paymobTransaction($order);

        // Too recent to check yet.
        $this->artisan('m3een:payments-reconcile')->assertSuccessful();
        $this->assertSame(Order::PENDING, $this->latestOrder($this->a)->status);

        $this->travel(15)->minutes();
        $this->artisan('m3een:payments-reconcile')->assertSuccessful();

        $order = $this->latestOrder($this->a);
        $this->assertSame(Order::PAID, $order->status);
        $this->inTenant($this->a, function () {
            $this->assertSame('query', DB::table('payment_transactions')->value('confirmed_by'));
            $this->assertTrue(Enrollment::query()->sole()->grantsAccess());
        });
    }

    public function test_an_unpaid_order_expires_and_a_late_payment_is_still_honoured_but_flagged(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        $this->travel(49)->hours();
        $this->artisan('m3een:payments-reconcile')->assertSuccessful();
        $this->assertSame(Order::EXPIRED, $this->latestOrder($this->a)->status);

        // The student paid at the last moment and the webhook arrives late.
        $this->paymobCallback($this->paymob, $this->paymobTransaction($order))->assertOk();
        $this->assertSame(Order::PAID, $this->latestOrder($this->a)->status);
        $this->assertSame('paid_after_close', $this->inTenant($this->a, fn () => ReconciliationIssue::query()->sole()->kind));
    }

    public function test_a_webhook_that_failed_is_retried_by_the_command(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        // A signed event was stored, but applying it failed (say, a
        // deadlock) and the transaction rolled back. The next run applies it.
        $obj = $this->paymobTransaction($order);
        $body = (string) json_encode(['type' => 'TRANSACTION', 'obj' => $obj]);
        $parsed = app(GatewayRegistry::class)->get('paymob')
            ->parseWebhook($this->paymob, $body, [], ['hmac' => PaymobGateway::hmacFor(self::PAYMOB_HMAC, $obj)]);
        $this->inTenant($this->a, function () use ($parsed) {
            [$stored] = app(WebhookProcessor::class)->store($this->paymob, $parsed);
            $stored->forceFill(['status' => 'failed', 'attempts' => 1, 'last_error' => 'deadlock'])->save();
        });
        $this->assertSame(Order::PENDING, $this->latestOrder($this->a)->status);

        $this->artisan('m3een:payments-reconcile')->assertSuccessful();

        $this->inTenant($this->a, function () {
            $this->assertSame(['processed', 2], [WebhookEvent::query()->sole()->status, WebhookEvent::query()->sole()->attempts]);
            $this->assertSame(1, Enrollment::query()->count());
        });
        $this->assertSame(Order::PAID, $this->latestOrder($this->a)->status);
    }

    public function test_verify_paid_flags_a_paid_order_the_gateway_no_longer_reports_as_paid(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);
        $this->paymobCallback($this->paymob, $this->paymobTransaction($order))->assertOk();

        $this->paymobInquiry = $this->paymobTransaction($order, ['success' => false, 'is_voided' => true]);
        $this->artisan('m3een:payments-reconcile')->assertSuccessful();
        $this->assertSame(0, $this->inTenant($this->a, fn () => ReconciliationIssue::query()->count()));

        $this->artisan('m3een:payments-reconcile', ['--verify-paid' => true])->assertSuccessful();
        $issue = $this->inTenant($this->a, fn () => ReconciliationIssue::query()->sole());
        $this->assertSame(['status_mismatch', 'paid', 'failed'], [$issue->kind, $issue->expected, $issue->actual]);

        // Flagged once, not on every run; the order is left for a person.
        $this->artisan('m3een:payments-reconcile', ['--verify-paid' => true])->assertSuccessful();
        $this->assertSame(1, $this->inTenant($this->a, fn () => ReconciliationIssue::query()->count()));
        $this->assertSame(Order::PAID, $this->latestOrder($this->a)->status);
    }

    public function test_the_academy_ledger_cannot_be_changed_or_deleted(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $this->paymobCallback($this->paymob, $this->paymobTransaction($this->latestOrder($this->a)))->assertOk();

        foreach ([
            'update' => fn () => DB::table('academy_ledger_entries')->update(['amount_minor' => 1]),
            'delete' => fn () => DB::table('academy_ledger_entries')->delete(),
            'model update' => fn () => LedgerEntry::query()->firstOrFail()->update(['memo' => 'x']),
        ] as $what => $write) {
            try {
                $this->inTenant($this->a, $write);
                $this->fail("The ledger accepted a {$what}.");
            } catch (QueryException|\LogicException $e) {
                $this->assertTrue($e instanceof \LogicException || $e->getCode() === '42501', "{$what}: ".$e->getMessage());
            }
        }

        // Wrong signs are refused too.
        try {
            $order = $this->latestOrder($this->a);
            $this->inTenant($this->a, fn () => LedgerEntry::query()->create(['entry_type' => 'refund', 'order_id' => $order->id, 'amount_minor' => 100, 'currency' => 'EGP', 'occurred_at' => now()]));
            $this->fail('A positive refund row was accepted.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }

        $this->assertSame(50000, (int) $this->inTenant($this->a, fn () => LedgerEntry::query()->sum('amount_minor')));
    }

    public function test_the_report_shows_totals_and_the_export_is_safe_and_audited(): void
    {
        $this->onPlan($this->a, 'professional'); // exports are an advanced-reports feature
        $this->buy($this->a, $this->student, 'algebra');
        $this->paymobCallback($this->paymob, $this->paymobTransaction($this->latestOrder($this->a)))->assertOk();
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->get($this->host($this->a, '/manage/payments/reports'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/payments/reports')
                ->where('totals.0.currency', 'EGP')
                ->where('totals.0.sales', 50000)
                ->where('totals.0.net', 50000)
                ->where('byProvider.0.provider', 'paymob'));

        $response = $this->get($this->host($this->a, '/manage/payments/export'));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('sale,', $csv);
        $this->assertStringContainsString('500.00,EGP', $csv);
        // A memo that starts like a formula never reaches the sheet as one.
        $this->assertDoesNotMatchRegularExpression('/,"?=HYPERLINK/', $csv);

        $this->assertSame(1, $this->inTenant($this->a, fn () => AuditLog::query()->where('action', 'payments.ledger_exported')->count()));
    }

    public function test_only_finance_roles_see_reports_and_export(): void
    {
        $this->onPlan($this->a, 'professional'); // exports are an advanced-reports feature
        $accountant = $this->member($this->a, 'accountant');
        $support = $this->member($this->a, 'support_staff');
        $teacher = $this->member($this->a, 'teacher');

        $this->actingAs($accountant)->get($this->host($this->a, '/manage/payments/reports'))->assertOk();
        $this->actingAs($accountant)->get($this->host($this->a, '/manage/payments/export'))->assertOk();

        foreach ([$support, $teacher, $this->student] as $user) {
            $this->actingAs($user)->get($this->host($this->a, '/manage/payments/reports'))->assertForbidden();
            $this->actingAs($user)->get($this->host($this->a, '/manage/payments/export'))->assertForbidden();
        }
    }
}
