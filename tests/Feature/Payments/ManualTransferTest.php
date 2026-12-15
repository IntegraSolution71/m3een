<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Services\Reconciler;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Manual transfers (InstaPay, wallets, bank): the academy's details, the
 * student's receipt, staff approval through the normal payment path,
 * rejection and resubmission, and everything a student must not be able
 * to do.
 */
class ManualTransferTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private GatewayAccount $manual;

    private Course $course;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake((string) config('m3een.files_disk'));

        $this->a = $this->academy('alpha');
        $this->manual = $this->manualAccount($this->a);
        $this->course = $this->course($this->a, ['slug' => 'algebra', 'title' => 'الجبر', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->student = User::factory()->create();
    }

    public function test_the_owner_sets_up_transfer_details_which_need_at_least_one_way_to_pay(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->inTenant($this->a, fn () => GatewayAccount::query()->delete());

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($this->a, '/manage/payments/gateways/manual'), ['credentials' => ['instructions' => 'اكتب رقم الطلب']])
            ->assertRedirect();
        $account = $this->inTenant($this->a, fn () => GatewayAccount::query()->sole());
        $this->assertSame('failed', $account->status);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($this->a, '/manage/payments/gateways/manual'), ['mode' => 'test', 'credentials' => ['wallet_number' => '01000000000', 'review_minutes' => '20']])
            ->assertRedirect();
        $account = $this->inTenant($this->a, fn () => GatewayAccount::query()->sole());
        $this->assertSame(['active', 'live'], [$account->status, $account->mode], 'Manual transfers are always real money.');
    }

    public function test_buying_by_transfer_keeps_the_student_on_the_order_page_with_the_academys_details(): void
    {
        $response = $this->buy($this->a, $this->student, 'algebra', provider: 'manual');

        $order = $this->latestOrder($this->a);
        $this->assertSame('http://alpha.m3een.test/orders/'.$order->id, $response->headers->get('X-Inertia-Location'));
        $this->assertSame(['pending', 'manual', 'live', 'manual:'.$order->number], [$order->status, $order->provider, $order->mode, $order->gateway_ref]);

        $this->actingAs($this->student)->get($this->host($this->a, '/orders/'.$order->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('orders/show')
                ->where('canPay', false)
                ->where('transfer.details.wallet_number', '01000000000')
                ->where('transfer.details.instapay', 'alpha@instapay')
                ->where('transfer.details.review_minutes', 30)
                ->where('transfer.canUpload', true)
                ->where('transfer.receipts', []));
    }

    public function test_a_receipt_waits_for_review_and_staff_who_manage_orders_are_told(): void
    {
        $accountant = $this->member($this->a, 'accountant');
        $admin = $this->member($this->a, 'academy_admin');
        $order = $this->transferOrder();
        $this->travel(1)->hours();

        $this->upload($order)->assertRedirect()->assertSessionHas('status', 'receipt-submitted');

        $order = $this->reload($order);
        $this->inTenant($this->a, function () use ($order, $accountant, $admin) {
            $receipt = PaymentReceipt::query()->sole();
            $this->assertSame(['submitted', 'wallet', '01011111111'], [$receipt->status, $receipt->method, $receipt->sender_reference]);
            $this->assertSame(Order::PENDING, $order->status);
            $this->assertSame(0, Enrollment::query()->count());
            $this->assertSame(0, PaymentTransaction::query()->count());
            // The order stays open while the receipt waits.
            $this->assertTrue($order->expires_at->gt(now()->addDays(13)));

            $told = Notification::query()->where('type', 'receipt_submitted')->pluck('membership_id')->all();
            $this->assertContains($this->membershipOf($this->a, $accountant)->id, $told);
            $this->assertContains($this->membershipOf($this->a, $this->ownerOf($this->a))->id, $told);
            $this->assertNotContains($this->membershipOf($this->a, $admin)->id, $told, 'orders.view alone cannot approve.');
        });

        // A second receipt while the first waits is refused.
        $this->upload($order)->assertSessionHasErrors('receipt');
    }

    public function test_approval_records_one_payment_enrolls_the_student_and_writes_the_ledger(): void
    {
        $accountant = $this->member($this->a, 'accountant');
        $order = $this->transferOrder();
        $this->upload($order);
        $receipt = $this->inTenant($this->a, fn () => PaymentReceipt::query()->sole());

        $this->actingAs($accountant)
            ->post($this->host($this->a, "/manage/payments/receipts/{$receipt->id}/approve"))
            ->assertRedirect()
            ->assertSessionHas('status', 'receipt-approved');

        $order = $this->reload($order);
        $this->assertSame(Order::PAID, $order->status);
        $this->assertSame(50000, $order->paid_minor);

        $this->inTenant($this->a, function () use ($order, $receipt) {
            $charge = PaymentTransaction::query()->sole();
            $this->assertSame(['charge', 'succeeded', 'staff', 'receipt:'.$receipt->id, 'wallet'], [$charge->type, $charge->status, $charge->confirmed_by, $charge->gateway_ref, $charge->payment_method]);
            $this->assertSame([['sale', 50000]], LedgerEntry::query()->get()->map(fn ($l) => [$l->entry_type, $l->amount_minor])->all());
            $enrollment = Enrollment::query()->sole();
            $this->assertSame($order->id, $enrollment->order_id);
            $this->assertTrue($enrollment->grantsAccess());
            $this->assertSame('approved', PaymentReceipt::query()->sole()->status);
            $this->assertSame(1, Notification::query()->where('type', 'payment_received')->count());
        });

        // A second click, or a second reviewer, changes nothing.
        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/payments/receipts/{$receipt->id}/approve"))
            ->assertSessionHasErrors('receipt');
        $this->assertSame(1, $this->inTenant($this->a, fn () => PaymentTransaction::query()->count()));
        $this->assertSame(1, $this->inTenant($this->a, fn () => LedgerEntry::query()->count()));

        // Reconciliation agrees with the approval.
        $this->inTenant($this->a, fn () => app(Reconciler::class)->run(verifyPaid: true));
        $this->assertSame(Order::PAID, $this->reload($order)->status);
    }

    public function test_a_rejected_receipt_tells_the_student_why_and_they_can_send_another(): void
    {
        $order = $this->transferOrder();
        $this->upload($order);
        $receipt = $this->inTenant($this->a, fn () => PaymentReceipt::query()->sole());

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/payments/receipts/{$receipt->id}/reject"), ['reason' => 'المبلغ غير مكتمل'])
            ->assertSessionHas('status', 'receipt-rejected');

        $this->assertSame(Order::PENDING, $this->reload($order)->status);
        $this->inTenant($this->a, function () {
            $this->assertSame('rejected', PaymentReceipt::query()->sole()->status);
            $note = Notification::query()->where('type', 'receipt_rejected')->sole();
            $this->assertSame('المبلغ غير مكتمل', $note->data['reason']);
            $this->assertSame(0, Enrollment::query()->count());
        });

        $this->actingAs($this->student)->get($this->host($this->a, '/orders/'.$order->id))
            ->assertInertia(fn ($page) => $page
                ->where('transfer.canUpload', true)
                ->where('transfer.receipts.0.rejection_reason', 'المبلغ غير مكتمل'));

        $this->upload($order)->assertSessionHas('status', 'receipt-submitted');
        $this->assertSame(2, $this->inTenant($this->a, fn () => PaymentReceipt::query()->count()));
    }

    public function test_students_cannot_review_or_see_other_students_receipts_and_webhooks_cannot_pay(): void
    {
        $order = $this->transferOrder();
        $this->upload($order);
        $receipt = $this->inTenant($this->a, fn () => PaymentReceipt::query()->sole());

        // The student who uploaded it cannot approve it.
        $this->actingAs($this->student)->post($this->host($this->a, "/manage/payments/receipts/{$receipt->id}/approve"))->assertNotFound();
        $this->actingAs($this->student)->get($this->host($this->a, '/manage/payments/receipts'))->assertForbidden();

        // Another student sees neither the order nor the receipt file.
        $other = User::factory()->create();
        $this->member($this->a, 'student', $other);
        $this->actingAs($other)->get($this->host($this->a, "/orders/{$order->id}/receipts/{$receipt->id}"))->assertNotFound();
        $this->actingAs($other)->get($this->host($this->a, "/manage/payments/receipts/{$receipt->id}/file"))->assertNotFound();

        // The owner of the receipt and the staff can open it.
        $this->actingAs($this->student)->get($this->host($this->a, "/orders/{$order->id}/receipts/{$receipt->id}"))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, "/manage/payments/receipts/{$receipt->id}/file"))->assertOk();

        // No webhook route exists for manual transfers.
        $this->postJson($this->central("/webhooks/payments/manual/{$this->manual->id}"), ['paid' => true])->assertNotFound();

        $this->assertSame(Order::PENDING, $this->reload($order)->status);
    }

    public function test_the_upload_accepts_only_images_and_pdf_for_an_open_transfer_order(): void
    {
        $order = $this->transferOrder();

        $this->actingAs($this->student)
            ->post($this->host($this->a, "/orders/{$order->id}/receipt"), [
                'receipt' => UploadedFile::fake()->create('evil.html', 10, 'text/html'),
                'method' => 'wallet',
            ])
            ->assertSessionHasErrors('receipt');

        $this->actingAs($this->student)
            ->post($this->host($this->a, "/orders/{$order->id}/receipt"), [
                'receipt' => UploadedFile::fake()->image('r.png'),
                'method' => 'cash',
            ])
            ->assertSessionHasErrors('method');

        $this->inTenant($this->a, fn () => $order->forceFill(['status' => Order::CANCELLED])->save());
        $this->upload($order)->assertSessionHasErrors('receipt');
        $this->assertSame(0, $this->inTenant($this->a, fn () => PaymentReceipt::query()->count()));
    }

    public function test_a_refund_of_a_transfer_is_recorded_as_returned_by_the_academy(): void
    {
        $order = $this->transferOrder();
        $this->upload($order);
        $receipt = $this->inTenant($this->a, fn () => PaymentReceipt::query()->sole());
        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->post($this->host($this->a, "/manage/payments/receipts/{$receipt->id}/approve"));

        $this->actingAs($owner)
            ->post($this->host($this->a, "/manage/orders/{$order->id}/refunds"), ['amount' => '500.00', 'reason' => 'سحب', 'revoke_access' => true])
            ->assertRedirect();

        $this->assertSame(Order::REFUNDED, $this->reload($order)->status);
        $this->inTenant($this->a, function () {
            $this->assertSame(Refund::SUCCEEDED, Refund::query()->sole()->status);
            $this->assertStringStartsWith('manual-refund:', (string) Refund::query()->sole()->gateway_ref);
            $this->assertFalse(Enrollment::query()->sole()->grantsAccess());
        });
    }

    public function test_receipts_of_one_academy_are_invisible_to_another(): void
    {
        $order = $this->transferOrder();
        $this->upload($order);
        $receipt = $this->inTenant($this->a, fn () => PaymentReceipt::query()->sole());

        $b = $this->academy('beta');
        $this->manualAccount($b);
        $ownerB = $this->ownerOf($b);

        $this->actingAs($ownerB)->post($this->host($b, "/manage/payments/receipts/{$receipt->id}/approve"))->assertNotFound();
        $this->actingAs($ownerB)->get($this->host($b, "/manage/payments/receipts/{$receipt->id}/file"))->assertNotFound();
        $this->actingAs($ownerB)->get($this->host($b, '/manage/payments/receipts'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('receipts', [])->where('waiting', 0));
        $this->assertSame(0, $this->inTenant($b, fn () => PaymentReceipt::query()->count()));
        $this->assertSame(Order::PENDING, $this->reload($order)->status);
    }

    public function test_the_queue_lists_waiting_receipts_with_the_order_and_student(): void
    {
        $order = $this->transferOrder();
        $this->upload($order);

        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, '/manage/payments/receipts'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('manage/payments/receipts')
                ->where('waiting', 1)
                ->where('receipts.0.order.number', $order->number)
                ->where('receipts.0.order.student.email', $this->student->email)
                ->where('receipts.0.can_review', true));
    }

    private function manualAccount(Tenant $tenant): GatewayAccount
    {
        return $this->inTenant($tenant, fn () => GatewayAccount::query()->create([
            'provider' => 'manual',
            'mode' => 'live',
            'status' => 'active',
            'verified_at' => now(),
            'credentials_enc' => ['instapay' => $tenant->slug.'@instapay', 'wallet_number' => '01000000000'],
        ]));
    }

    private function transferOrder(): Order
    {
        $this->buy($this->a, $this->student, 'algebra', provider: 'manual');

        return $this->latestOrder($this->a);
    }

    private function reload(Order $order): Order
    {
        return $this->inTenant($this->a, fn () => $order->fresh());
    }

    private function upload(Order $order): TestResponse
    {
        return $this->actingAs($this->student)->post($this->host($this->a, "/orders/{$order->id}/receipt"), [
            'receipt' => UploadedFile::fake()->image('receipt.jpg', 600, 900),
            'method' => 'wallet',
            'sender_reference' => '01011111111',
        ]);
    }
}
