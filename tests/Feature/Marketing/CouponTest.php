<?php

namespace Tests\Feature\Marketing;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\CouponRedemption;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Coupons (phase 8): made on the marketing page (marketing tools on the
 * plan), checked at checkout, counted as used when the order is paid,
 * once per student, and never past their limit.
 */
class CouponTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private GatewayAccount $paymob;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();
        $this->a = $this->onPlan($this->academy('alpha'), 'basic');
        $this->paymob = $this->gatewayAccount($this->a);
        $this->course = $this->course($this->a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
    }

    /** @param array<string, mixed> $attributes */
    private function coupon(array $attributes = []): Coupon
    {
        return $this->inTenant($this->a, fn () => Coupon::query()->create([
            'code' => 'SAVE20',
            'kind' => 'percent',
            'value' => 20,
            ...$attributes,
        ]));
    }

    private function buyWith(User $student, string $code, string $slug = 'algebra'): TestResponse
    {
        return $this->actingAs($student)->post($this->host($this->a, "/courses/{$slug}/buy"), ['coupon' => $code], ['X-Inertia' => 'true']);
    }

    public function test_the_marketing_page_creates_coupons_on_a_plan_with_marketing_tools(): void
    {
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->post($this->host($this->a, '/manage/marketing/coupons'), [
            'code' => ' welcome ', 'kind' => 'fixed', 'value' => '75.50', 'currency' => 'EGP', 'applies_to' => 'course', 'course_id' => $this->course->id, 'max_uses' => 10,
        ])->assertSessionHasNoErrors();

        $coupon = $this->inTenant($this->a, fn () => Coupon::query()->sole());
        $this->assertSame(['WELCOME', 'fixed', 7550, 'EGP', $this->course->id], [$coupon->code, $coupon->kind, $coupon->value, $coupon->currency, $coupon->course_id]);

        // The same code twice is refused; so is a percent over 100.
        $this->actingAs($owner)->post($this->host($this->a, '/manage/marketing/coupons'), ['code' => 'WELCOME', 'kind' => 'percent', 'value' => 10, 'applies_to' => 'all'])
            ->assertSessionHasErrors('code');
        $this->actingAs($owner)->post($this->host($this->a, '/manage/marketing/coupons'), ['code' => 'BIG', 'kind' => 'percent', 'value' => 120, 'applies_to' => 'all'])
            ->assertSessionHasErrors('value');

        $this->actingAs($owner)->get($this->host($this->a, '/manage/marketing'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/marketing')->where('enabled', true)->has('coupons', 1)->where('coupons.0.code', 'WELCOME'));
    }

    public function test_without_marketing_tools_coupons_cannot_be_made_but_can_be_paused(): void
    {
        $b = $this->academy('beta');
        $owner = $this->ownerOf($b);
        $this->actingAs($owner)->post($this->host($b, '/manage/marketing/coupons'), ['code' => 'NOPE', 'kind' => 'percent', 'value' => 10, 'applies_to' => 'all'])
            ->assertSessionHasErrors('billing');

        $coupon = $this->inTenant($b, fn () => Coupon::query()->create(['code' => 'OLD', 'kind' => 'percent', 'value' => 10]));
        $this->actingAs($owner)->put($this->host($b, "/manage/marketing/coupons/{$coupon->id}/active"), ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($this->inTenant($b, fn () => $coupon->refresh()->is_active));
    }

    public function test_only_whole_academy_marketers_manage_marketing(): void
    {
        $manager = $this->member($this->a, 'branch_manager', User::factory()->withTwoFactor()->create(), $this->branch($this->a)->id);
        $teacher = $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create());

        $this->actingAs($manager)->get($this->host($this->a, '/manage/marketing'))->assertForbidden();
        $this->actingAs($teacher)->get($this->host($this->a, '/manage/marketing'))->assertForbidden();
        $this->actingAs($teacher)->post($this->host($this->a, '/manage/marketing/coupons'), ['code' => 'X1X', 'kind' => 'percent', 'value' => 50, 'applies_to' => 'all'])->assertForbidden();
    }

    public function test_a_coupon_lowers_the_order_and_is_counted_when_paid(): void
    {
        $coupon = $this->coupon();
        $student = User::factory()->create();

        $this->buyWith($student, 'save20')->assertStatus(409);

        $order = $this->latestOrder($this->a);
        $this->assertSame([50000, 10000, 40000, $coupon->id], [$order->subtotal_minor, $order->discount_minor, $order->total_minor, $order->coupon_id]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/intention/') && $r['amount'] === 40000);

        // Not used until paid.
        $this->assertSame(0, $this->inTenant($this->a, fn () => CouponRedemption::query()->count()));

        $this->paymobCallback($this->paymob, $this->paymobTransaction($order))->assertOk();

        $redemption = $this->inTenant($this->a, fn () => CouponRedemption::query()->sole());
        $this->assertSame([$order->id, 10000, 'EGP'], [$redemption->order_id, $redemption->discount_minor, $redemption->currency]);
        $this->assertSame(Order::PAID, $this->latestOrder($this->a)->status);
    }

    public function test_a_coupon_that_covers_the_price_enrolls_without_payment(): void
    {
        $this->coupon(['code' => 'FREE100', 'value' => 100]);
        $student = User::factory()->create();

        $this->buyWith($student, 'FREE100')->assertRedirect('/learn');

        $this->inTenant($this->a, function () {
            $this->assertSame(0, Order::query()->count());
            $this->assertSame('coupon', Enrollment::query()->sole()->source);
            $this->assertNull(CouponRedemption::query()->sole()->order_id);
            $this->assertSame(50000, CouponRedemption::query()->sole()->discount_minor);
        });
    }

    public function test_each_student_uses_a_coupon_once_and_the_limit_holds(): void
    {
        $this->coupon(['code' => 'ONE', 'value' => 100, 'max_uses' => 1]);
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->buyWith($first, 'ONE')->assertRedirect('/learn');
        $other = $this->course($this->a, ['slug' => 'geometry', 'price_minor' => 30000, 'currency' => 'EGP']);
        $this->buyWith($first, 'ONE', 'geometry')->assertSessionHasErrors('coupon');
        $this->buyWith($second, 'ONE')->assertSessionHasErrors('coupon');
        $this->assertNotNull($other);
    }

    public function test_an_open_checkout_holds_its_use_until_it_expires(): void
    {
        $this->coupon(['code' => 'LAST', 'max_uses' => 1]);
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->buyWith($first, 'LAST')->assertStatus(409);
        $this->buyWith($second, 'LAST')->assertSessionHasErrors(['coupon' => __('This coupon has been fully used.')]);

        // The first buyer clicking again reuses their own checkout.
        $this->buyWith($first, 'LAST')->assertStatus(409);
        $this->assertSame(1, $this->inTenant($this->a, fn () => Order::query()->count()));

        // Once the unpaid order expires, the use is free again.
        $this->travel(3)->days();
        $this->buyWith($second, 'LAST')->assertStatus(409);
    }

    public function test_coupons_are_refused_when_wrong_for_the_item_expired_or_unknown(): void
    {
        $other = $this->course($this->a, ['slug' => 'geometry', 'price_minor' => 30000, 'currency' => 'EGP']);
        $this->coupon(['code' => 'GEO', 'applies_to' => 'course', 'course_id' => $other->id]);
        $this->coupon(['code' => 'USD5', 'kind' => 'fixed', 'value' => 500, 'currency' => 'USD']);
        $this->coupon(['code' => 'GONE', 'ends_at' => now()->subDay()]);
        $this->coupon(['code' => 'SOON', 'starts_at' => now()->addDay()]);
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $student = User::factory()->create();

        foreach (['GEO', 'USD5', 'GONE', 'SOON', 'OFF', 'NOSUCH'] as $code) {
            $this->buyWith($student, $code)->assertSessionHasErrors('coupon');
        }
        $this->assertSame(0, $this->inTenant($this->a, fn () => Order::query()->count()));
    }

    public function test_a_used_coupon_is_paused_not_deleted_and_keeps_its_terms(): void
    {
        $coupon = $this->coupon(['code' => 'KEEP', 'value' => 100]);
        $this->buyWith(User::factory()->create(), 'KEEP');
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->put($this->host($this->a, "/manage/marketing/coupons/{$coupon->id}"), [
            'code' => 'CHANGED', 'kind' => 'percent', 'value' => 5, 'applies_to' => 'all', 'max_uses' => 50,
        ])->assertSessionHasNoErrors();
        $coupon = $this->inTenant($this->a, fn () => $coupon->refresh());
        $this->assertSame(['KEEP', 100, 50], [$coupon->code, $coupon->value, $coupon->max_uses]);

        $this->actingAs($owner)->delete($this->host($this->a, "/manage/marketing/coupons/{$coupon->id}"))->assertSessionHas('status', 'coupon-paused');
        $this->assertFalse($this->inTenant($this->a, fn () => $coupon->refresh()->is_active));
    }
}
