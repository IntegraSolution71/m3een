<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\BundleItem;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CoursePrerequisite;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Gateways\PaymobGateway;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\ReconciliationIssue;
use App\Modules\Payments\Models\WebhookEvent;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Buying a course or bundle with the academy's own Paymob account: the
 * order, the hosted checkout, confirmation only by a signed webhook or a
 * server-side query, automatic enrollment, idempotency, and the checks
 * that refuse a purchase.
 */
class CheckoutTest extends TestCase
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
        $this->course = $this->course($this->a, ['slug' => 'algebra', 'title' => 'الجبر', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->student = User::factory()->create();
    }

    public function test_buying_creates_a_pending_order_and_sends_the_student_to_paymobs_hosted_page(): void
    {
        $response = $this->buy($this->a, $this->student, 'algebra');

        // Inertia's external redirect to the gateway.
        $response->assertStatus(409);
        $this->assertStringStartsWith('https://eg.checkout.paymob.com/?publicKey=pk_test&clientSecret=egy_csk_test_123', (string) $response->headers->get('X-Inertia-Location'));

        $order = $this->latestOrder($this->a);
        $this->assertSame(Order::PENDING, $order->status);
        $this->assertSame(50000, $order->total_minor);
        $this->assertSame('paymob', $order->provider);
        $this->assertSame('test', $order->mode);
        $this->assertNotNull($order->gateway_ref);
        $this->assertSame(['course'], $this->inTenant($this->a, fn () => $order->items()->pluck('item_type')->all()));

        // The student joined the academy as a student, but is not enrolled yet.
        $this->assertSame(['student'], $this->rolesIn($this->a, $this->student));
        $this->assertSame(0, $this->inTenant($this->a, fn () => Enrollment::query()->count()));

        Http::assertSent(function (HttpRequest $request) use ($order) {
            if (! str_ends_with($request->url(), '/v1/intention/')) {
                return false;
            }

            return $request->header('Authorization')[0] === 'Token sk_test'
                && $request['amount'] === 50000
                && $request['currency'] === 'EGP'
                && $request['payment_methods'] === [111, 222]
                && $request['special_reference'] === $order->number
                && $request['notification_url'] === 'http://app.m3een.test/webhooks/payments/paymob/'.$this->paymob->id
                && $request['redirection_url'] === 'http://alpha.m3een.test/orders/'.$order->id.'/return'
                && ! str_contains($request->body(), 'card_number');
        });
    }

    public function test_a_signed_webhook_marks_the_order_paid_enrolls_the_student_and_writes_the_ledger(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order))->assertOk();

        $order = $this->latestOrder($this->a);
        $this->assertSame(Order::PAID, $order->status);
        $this->assertSame(50000, $order->paid_minor);
        $this->assertNotNull($order->fulfilled_at);

        $enrollment = $this->inTenant($this->a, fn () => Enrollment::query()->sole());
        $this->assertSame('order', $enrollment->source);
        $this->assertSame($order->id, $enrollment->order_id);
        $this->assertTrue($enrollment->grantsAccess());

        $this->inTenant($this->a, function () use ($order) {
            $charge = PaymentTransaction::query()->sole();
            $this->assertSame(['charge', 'succeeded', 'webhook', '70000001', 50000], [$charge->type, $charge->status, $charge->confirmed_by, $charge->gateway_ref, $charge->amount_minor]);
            // The stored gateway answer carries no card number or personal data.
            $this->assertArrayNotHasKey('pan', (array) ($charge->raw['source_data'] ?? []));
            $this->assertSame([['sale', 50000]], LedgerEntry::query()->get()->map(fn ($l) => [$l->entry_type, $l->amount_minor])->all());
            $this->assertSame('processed', WebhookEvent::query()->sole()->status);
            $this->assertSame('payment_received', Notification::query()->sole()->type);
            $this->assertSame(0, $order->commission_minor);
        });

        $this->actingAs($this->student)->get($this->host($this->a, '/orders/'.$order->id))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('orders/show')->where('order.status', 'paid'));
    }

    public function test_the_same_webhook_delivered_again_changes_nothing(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);
        $obj = $this->paymobTransaction($order);

        $this->paymobCallback($this->paymob, $obj)->assertOk();
        $this->paymobCallback($this->paymob, $obj)->assertOk();
        $this->paymobCallback($this->paymob, $obj)->assertOk();

        $this->inTenant($this->a, function () {
            $this->assertSame(1, PaymentTransaction::query()->count());
            $this->assertSame(1, LedgerEntry::query()->count());
            $this->assertSame(1, WebhookEvent::query()->count());
            $this->assertSame(1, Enrollment::query()->count());
            $this->assertSame(1, Notification::query()->count());
        });
    }

    public function test_the_browser_coming_back_with_success_in_the_address_does_not_mark_the_order_paid(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        // Paymob has nothing for this order yet.
        $this->actingAs($this->student)
            ->get($this->host($this->a, '/orders/'.$order->id.'/return?success=true&txn_response_code=APPROVED&id=1&hmac=forged'))
            ->assertRedirect('/orders/'.$order->id);

        $this->assertSame(Order::PENDING, $this->latestOrder($this->a)->status);
        $this->assertSame(0, $this->inTenant($this->a, fn () => Enrollment::query()->count()));
    }

    public function test_the_return_page_asks_paymob_server_side_and_records_a_confirmed_payment(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);
        $this->paymobInquiry = $this->paymobTransaction($order, ['id' => 70000555]);

        $this->actingAs($this->student)->get($this->host($this->a, '/orders/'.$order->id.'/return'))->assertRedirect();

        $this->assertSame(Order::PAID, $this->latestOrder($this->a)->status);
        $this->inTenant($this->a, fn () => $this->assertSame('query', PaymentTransaction::query()->sole()->confirmed_by));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/transaction_inquiry') && $r['merchant_order_id'] === $order->number && $r->header('Authorization')[0] === 'Bearer auth-token');

        // The webhook arriving afterwards is recorded but adds nothing.
        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['id' => 70000555]))->assertOk();
        $this->inTenant($this->a, fn () => $this->assertSame([1, 1, 1], [PaymentTransaction::query()->count(), LedgerEntry::query()->count(), Enrollment::query()->count()]));
    }

    public function test_a_webhook_with_a_bad_signature_is_refused_and_not_stored(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order), 'not-the-secret')->assertUnauthorized();

        // A changed amount after signing breaks the signature too.
        $obj = $this->paymobTransaction($order);
        $hmac = PaymobGateway::hmacFor(self::PAYMOB_HMAC, $obj);
        $obj['amount_cents'] = 1;
        $this->call('POST', $this->central("/webhooks/payments/paymob/{$this->paymob->id}?hmac={$hmac}"), [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode(['type' => 'TRANSACTION', 'obj' => $obj]))
            ->assertUnauthorized();

        // An unknown account id gets the same answer.
        $this->call('POST', $this->central('/webhooks/payments/paymob/'.Str::uuid()), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertUnauthorized();

        $this->assertSame(Order::PENDING, $this->latestOrder($this->a)->status);
        $this->inTenant($this->a, fn () => $this->assertSame(0, WebhookEvent::query()->count()));
    }

    public function test_a_declined_card_keeps_the_order_open_for_another_try(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['id' => 1, 'success' => false, 'data' => ['message' => 'Declined']]))->assertOk();
        $this->assertSame(Order::PENDING, $this->latestOrder($this->a)->status);
        $this->assertSame('Declined', $this->latestOrder($this->a)->failure_reason);

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['id' => 2]))->assertOk();
        $this->assertSame(Order::PAID, $this->latestOrder($this->a)->status);
        $this->inTenant($this->a, function () {
            $this->assertSame(['failed', 'succeeded'], PaymentTransaction::query()->orderBy('gateway_ref')->pluck('status')->all());
            $this->assertSame(0, ReconciliationIssue::query()->count());
        });
    }

    public function test_a_payment_for_a_different_amount_does_not_enroll_and_is_flagged(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['amount_cents' => 100]))->assertOk();

        $this->assertSame(Order::PENDING, $this->latestOrder($this->a)->status);
        $this->inTenant($this->a, function () {
            $this->assertSame(0, Enrollment::query()->count());
            $this->assertSame(0, LedgerEntry::query()->count());
            $issue = ReconciliationIssue::query()->sole();
            $this->assertSame(['amount_mismatch', '50000', '100'], [$issue->kind, $issue->expected, $issue->actual]);
        });
    }

    public function test_a_second_payment_for_a_paid_order_is_booked_and_flagged_but_does_not_enroll_twice(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['id' => 1]))->assertOk();
        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['id' => 2]))->assertOk();

        $order = $this->latestOrder($this->a);
        $this->assertSame(100000, $order->paid_minor);
        $this->inTenant($this->a, function () {
            $this->assertSame(1, Enrollment::query()->count());
            $this->assertSame(100000, (int) LedgerEntry::query()->sum('amount_minor'));
            $this->assertSame('duplicate_payment', ReconciliationIssue::query()->sole()->kind);
        });
    }

    public function test_clicking_buy_twice_reuses_the_open_checkout(): void
    {
        $this->buy($this->a, $this->student, 'algebra')->assertStatus(409);
        $this->buy($this->a, $this->student, 'algebra')->assertStatus(409);

        $this->inTenant($this->a, fn () => $this->assertSame(1, Order::query()->count()));
        Http::assertSentCount(1);
    }

    public function test_purchases_that_make_no_sense_are_refused(): void
    {
        // Already enrolled.
        $this->member($this->a, 'student', $this->student);
        $this->enroll($this->a, $this->course, $this->student);
        $this->buy($this->a, $this->student, 'algebra')->assertSessionHasErrors('payment');

        // Free course.
        $this->course($this->a, ['slug' => 'free-one', 'price_minor' => 0]);
        $this->buy($this->a, $this->student, 'free-one')->assertSessionHasErrors('payment');

        // Prerequisites missing.
        $advanced = $this->course($this->a, ['slug' => 'advanced', 'price_minor' => 10000]);
        $this->inTenant($this->a, fn () => CoursePrerequisite::query()->create(['course_id' => $advanced->id, 'required_course_id' => $this->course->id]));
        $this->buy($this->a, $this->student, 'advanced')->assertSessionHasErrors('payment');

        // A currency no connected gateway takes (Paymob: EGP only).
        $this->course($this->a, ['slug' => 'in-dollars', 'price_minor' => 1000, 'currency' => 'USD']);
        $this->buy($this->a, $this->student, 'in-dollars')->assertSessionHasErrors('payment');

        // A draft course does not exist for visitors.
        $this->course($this->a, ['slug' => 'draft', 'price_minor' => 1000, 'status' => 'draft']);
        $this->buy($this->a, $this->student, 'draft')->assertNotFound();

        $this->inTenant($this->a, fn () => $this->assertSame(0, Order::query()->count()));
    }

    public function test_a_disabled_or_failing_gateway_is_not_offered(): void
    {
        $this->inTenant($this->a, fn () => GatewayAccount::query()->update(['is_enabled' => false]));

        $this->actingAs($this->student)->get($this->host($this->a, '/courses/algebra'))
            ->assertInertia(fn ($p) => $p->where('paymentOptions', []));
        $this->buy($this->a, $this->student, 'algebra')->assertSessionHasErrors('payment');

        $this->inTenant($this->a, fn () => GatewayAccount::query()->update(['is_enabled' => true, 'status' => 'failed']));
        $this->buy($this->a, $this->student, 'algebra')->assertSessionHasErrors('payment');

        $this->inTenant($this->a, fn () => GatewayAccount::query()->update(['status' => 'active']));
        $this->actingAs($this->student)->get($this->host($this->a, '/courses/algebra'))
            ->assertInertia(fn ($p) => $p->component('site/course')->where('paymentOptions', ['paymob']));
    }

    public function test_when_paymob_refuses_the_order_is_kept_as_failed_with_the_reason(): void
    {
        $this->paymobIntentionError = 'Invalid integration';

        $this->buy($this->a, $this->student, 'algebra')->assertSessionHasErrors('payment');

        $order = $this->latestOrder($this->a);
        $this->assertSame(Order::FAILED, $order->status);
        $this->assertStringContainsString('Invalid integration', (string) $order->failure_reason);
    }

    public function test_buying_a_bundle_enrolls_the_student_in_every_course_of_it(): void
    {
        $second = $this->course($this->a, ['slug' => 'geometry', 'price_minor' => 30000]);
        $bundle = $this->inTenant($this->a, function () use ($second) {
            $bundle = Bundle::query()->create(['title' => 'Maths pack', 'slug' => 'maths', 'price_minor' => 60000, 'currency' => 'EGP', 'status' => 'published', 'published_at' => now()]);
            BundleItem::query()->create(['bundle_id' => $bundle->id, 'course_id' => $this->course->id, 'position' => 1]);
            BundleItem::query()->create(['bundle_id' => $bundle->id, 'course_id' => $second->id, 'position' => 2]);

            return $bundle;
        });

        $this->buy($this->a, $this->student, 'maths', 'bundles')->assertStatus(409);
        $order = $this->latestOrder($this->a);
        $this->assertSame(60000, $order->total_minor);

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order))->assertOk();

        $this->inTenant($this->a, function () use ($order, $bundle) {
            $enrollments = Enrollment::query()->get();
            $this->assertCount(2, $enrollments);
            $this->assertTrue($enrollments->every(fn (Enrollment $e) => $e->order_id === $order->id && $e->bundle_id === $bundle->id && $e->source === 'order'));
        });

        // Bought already: a second purchase is refused.
        $this->buy($this->a, $this->student, 'maths', 'bundles')->assertSessionHasErrors('payment');
    }

    public function test_the_course_page_shows_the_buy_buttons_and_a_visitor_is_asked_to_sign_up(): void
    {
        $this->get($this->host($this->a, '/courses/algebra'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('paymentOptions', ['paymob']));
        $this->post($this->host($this->a, '/courses/algebra/buy'))->assertRedirect();
        $this->inTenant($this->a, fn () => $this->assertSame(0, Order::query()->count()));
    }

    public function test_a_student_sees_and_cancels_only_their_own_orders(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $order = $this->latestOrder($this->a);
        $other = $this->member($this->a, 'student');

        $this->actingAs($other)->get($this->host($this->a, '/orders/'.$order->id))->assertNotFound();
        $this->actingAs($other)->post($this->host($this->a, '/orders/'.$order->id.'/cancel'))->assertNotFound();
        $this->actingAs($other)->get($this->host($this->a, '/orders'))->assertInertia(fn ($p) => $p->has('orders', 0));

        $this->actingAs($this->student)->get($this->host($this->a, '/orders'))->assertInertia(fn ($p) => $p->component('orders/index')->has('orders', 1));
        $this->actingAs($this->student)->post($this->host($this->a, '/orders/'.$order->id.'/cancel'))->assertRedirect();
        $this->assertSame(Order::CANCELLED, $this->latestOrder($this->a)->status);
    }
}
