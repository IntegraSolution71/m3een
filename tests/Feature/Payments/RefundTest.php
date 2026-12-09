<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\ReconciliationIssue;
use App\Modules\Payments\Models\Refund;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Refunds through the academy's own gateway account: who may ask, who may
 * approve, partial and full refunds, a refund the gateway confirms later
 * by webhook, access removed, the ledger, and a refund made outside M3een.
 */
class RefundTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private GatewayAccount $paymob;

    private Course $course;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();

        $this->a = $this->academy('alpha');
        $this->paymob = $this->gatewayAccount($this->a);
        $this->course = $this->course($this->a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->student = User::factory()->create();
    }

    public function test_the_owner_issues_a_full_refund_which_removes_access_and_writes_the_ledger(): void
    {
        $order = $this->paidOrder();

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '500.00', 'reason' => 'طلب الطالب', 'revoke_access' => true])
            ->assertRedirect()
            ->assertSessionHas('status', 'refund-succeeded');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/void_refund/refund')
            && $r['transaction_id'] === '70000001' && $r['amount_cents'] === 50000);

        $this->inTenant($this->a, function () use ($order) {
            $order = $order->fresh();
            $this->assertSame(Order::REFUNDED, $order->status);
            $this->assertSame(50000, $order->refunded_minor);
            $this->assertSame(Refund::SUCCEEDED, Refund::query()->sole()->status);
            $this->assertSame(['charge', 'refund'], PaymentTransaction::query()->orderBy('type')->pluck('type')->all());
            $this->assertEqualsCanonicalizing([['sale', 50000], ['refund', -50000]], LedgerEntry::query()->get()->map(fn ($l) => [$l->entry_type, $l->amount_minor])->all());
            $this->assertSame(0, (int) LedgerEntry::query()->sum('amount_minor'));
            $this->assertFalse(Enrollment::query()->sole()->grantsAccess());
            $this->assertSame(1, Notification::query()->where('type', 'refund_completed')->count());
        });
    }

    public function test_a_partial_refund_can_keep_access_and_a_second_one_cannot_exceed_what_is_left(): void
    {
        $order = $this->paidOrder();
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)
            ->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '150', 'reason' => 'خصم', 'revoke_access' => false])
            ->assertSessionHas('status', 'refund-succeeded');

        $this->inTenant($this->a, function () use ($order) {
            $this->assertSame(Order::PARTIALLY_REFUNDED, $order->fresh()->status);
            $this->assertSame(35000, $order->fresh()->refundableMinor());
            $this->assertTrue(Enrollment::query()->sole()->grantsAccess());
        });

        $this->paymobRefund = ['id' => 880002, 'success' => true, 'pending' => false];
        $this->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '350.01', 'reason' => 'الباقي'])
            ->assertSessionHasErrors('amount');
        $this->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '350', 'reason' => 'الباقي'])
            ->assertSessionHas('status', 'refund-succeeded');

        $this->inTenant($this->a, function () use ($order) {
            $this->assertSame(Order::REFUNDED, $order->fresh()->status);
            $this->assertSame(0, $order->fresh()->refundableMinor());
            $this->assertSame(-50000, (int) LedgerEntry::query()->where('entry_type', 'refund')->sum('amount_minor'));
        });

        $this->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '1', 'reason' => 'مرة أخرى'])
            ->assertSessionHasErrors('amount');
    }

    public function test_a_student_asks_for_a_refund_and_the_owner_approves_it(): void
    {
        $order = $this->paidOrder();

        $this->actingAs($this->student)
            ->post($this->host($this->a, "/orders/{$order->id}/refund"), ['reason' => 'لم يناسبني المحتوى'])
            ->assertSessionHas('status', 'refund-requested');
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/void_refund/refund'));

        // Asking twice while one is open is refused.
        $this->post($this->host($this->a, "/orders/{$order->id}/refund"), ['reason' => 'مرة ثانية'])
            ->assertSessionHasErrors('amount');

        $refund = $this->inTenant($this->a, fn () => Refund::query()->sole());
        $this->assertSame([Refund::REQUESTED, 50000], [$refund->status, $refund->amount_minor]);

        // The student cannot approve their own request.
        $this->post($this->host($this->a, "/manage/refunds/{$refund->id}/approve"))->assertNotFound();

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/refunds/{$refund->id}/approve"), ['note' => 'موافق'])
            ->assertSessionHas('status', 'refund-succeeded');
        $this->assertSame(Order::REFUNDED, $this->latestOrder($this->a)->status);

        // A decided refund cannot be decided again.
        $this->post($this->host($this->a, "/manage/refunds/{$refund->id}/reject"), ['note' => 'مرفوض الآن'])
            ->assertSessionHasErrors('refund');
    }

    public function test_a_rejected_request_changes_nothing_and_another_request_is_allowed(): void
    {
        $order = $this->paidOrder();
        $this->actingAs($this->student)->post($this->host($this->a, "/orders/{$order->id}/refund"), ['reason' => 'أريد استرداد المبلغ']);
        $refund = $this->inTenant($this->a, fn () => Refund::query()->sole());

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/refunds/{$refund->id}/reject"), ['note' => 'انتهت مدة الاسترداد'])
            ->assertSessionHas('status', 'refund-rejected');

        $this->inTenant($this->a, function () use ($order) {
            $this->assertSame(Refund::REJECTED, Refund::query()->sole()->status);
            $this->assertSame(Order::PAID, $order->fresh()->status);
            $this->assertSame(0, LedgerEntry::query()->where('entry_type', 'refund')->count());
            $this->assertTrue(Enrollment::query()->sole()->grantsAccess());
        });

        $this->actingAs($this->student)->post($this->host($this->a, "/orders/{$order->id}/refund"), ['reason' => 'محاولة أخرى'])
            ->assertSessionHas('status', 'refund-requested');
    }

    public function test_roles_decide_who_may_request_and_approve(): void
    {
        $order = $this->paidOrder();
        $teacher = $this->member($this->a, 'teacher');
        $support = $this->member($this->a, 'support_staff');
        $accountant = $this->member($this->a, 'accountant');
        $other = $this->member($this->a, 'student');

        // A teacher has no order permissions; another student cannot see the order.
        $this->actingAs($teacher)->get($this->host($this->a, "/manage/orders/{$order->id}"))->assertNotFound();
        $this->actingAs($teacher)->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '1', 'reason' => 'abc'])->assertNotFound();
        $this->actingAs($other)->post($this->host($this->a, "/orders/{$order->id}/refund"), ['reason' => 'ليس طلبي'])->assertNotFound();

        // Support staff may only request; nothing reaches the gateway.
        $this->actingAs($support)->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '100', 'reason' => 'شكوى'])
            ->assertSessionHas('status', 'refund-requested');
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/void_refund/refund'));
        $refund = $this->inTenant($this->a, fn () => Refund::query()->sole());
        $this->post($this->host($this->a, "/manage/refunds/{$refund->id}/approve"))->assertNotFound();

        // The accountant approves.
        $this->actingAs($accountant)->post($this->host($this->a, "/manage/refunds/{$refund->id}/approve"))
            ->assertSessionHas('status', 'refund-succeeded');
        $this->assertSame(Order::PARTIALLY_REFUNDED, $this->latestOrder($this->a)->status);
    }

    public function test_a_refund_the_gateway_confirms_later_completes_on_its_signed_webhook(): void
    {
        $order = $this->paidOrder();
        $this->paymobRefund = ['id' => 880005, 'success' => false, 'pending' => true];

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '500', 'reason' => 'استرداد'])
            ->assertSessionHas('status', 'refund-processing');

        $this->inTenant($this->a, function () use ($order) {
            $this->assertSame(Order::PAID, $order->fresh()->status);
            $this->assertSame(0, LedgerEntry::query()->where('entry_type', 'refund')->count());
            $this->assertTrue(Enrollment::query()->sole()->grantsAccess());
        });

        $refundTxn = $this->paymobTransaction($order, ['id' => 880005, 'is_refund' => true]);
        $this->paymobCallback($this->paymob, $refundTxn)->assertOk();
        $this->paymobCallback($this->paymob, $refundTxn)->assertOk();

        $this->inTenant($this->a, function () use ($order) {
            $this->assertSame(Order::REFUNDED, $order->fresh()->status);
            $this->assertSame([Refund::SUCCEEDED, '880005'], [Refund::query()->sole()->status, Refund::query()->sole()->gateway_ref]);
            $this->assertSame('webhook', PaymentTransaction::query()->where('type', 'refund')->sole()->confirmed_by);
            $this->assertSame(1, LedgerEntry::query()->where('entry_type', 'refund')->count());
            $this->assertFalse(Enrollment::query()->sole()->grantsAccess());
        });
    }

    public function test_a_refund_the_gateway_refuses_is_kept_as_failed_and_the_order_stays_paid(): void
    {
        $order = $this->paidOrder();
        $this->paymobRefund = ['success' => false, 'pending' => false, 'data' => ['message' => 'Insufficient balance']];

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '500', 'reason' => 'استرداد'])
            ->assertSessionHas('status', 'refund-failed');

        $this->inTenant($this->a, function () use ($order) {
            $refund = Refund::query()->sole();
            $this->assertSame([Refund::FAILED, 'Insufficient balance'], [$refund->status, $refund->failure_reason]);
            $this->assertSame(Order::PAID, $order->fresh()->status);
            $this->assertSame(0, LedgerEntry::query()->where('entry_type', 'refund')->count());
        });
    }

    public function test_a_refund_made_in_the_gateway_dashboard_is_flagged_for_staff(): void
    {
        $order = $this->paidOrder();

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['id' => 990001, 'is_refund' => true]))->assertOk();

        $this->inTenant($this->a, function () use ($order) {
            $this->assertSame('refund_mismatch', ReconciliationIssue::query()->sole()->kind);
            $this->assertSame(Order::PAID, $order->fresh()->status);
            $this->assertSame(0, Refund::query()->count());
        });

        $issue = $this->inTenant($this->a, fn () => ReconciliationIssue::query()->sole());
        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/payment-issues/{$issue->id}/resolve"), ['note' => 'تم الاسترداد يدويًا'])
            ->assertSessionHas('status', 'issue-resolved');
        $this->assertNotNull($this->inTenant($this->a, fn () => $issue->fresh()->resolved_at));
    }

    public function test_an_unpaid_order_cannot_be_refunded(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '10', 'reason' => 'abc'])
            ->assertSessionHasErrors('amount');
        $this->actingAs($this->student)
            ->post($this->host($this->a, "/orders/{$order->id}/refund"), ['reason' => 'لم أدفع'])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, $this->inTenant($this->a, fn () => Refund::query()->count()));
    }

    private function paidOrder(): Order
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);
        $this->paymobCallback($this->paymob, $this->paymobTransaction($order))->assertOk();

        $order = $this->latestOrder($this->a);
        $this->assertSame(Order::PAID, $order->status);

        return $order;
    }
}
