<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\BundleItem;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Services\Fulfilment;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Monthly memberships: a bundle that renews. Each payment adds one period
 * from where the access ends; paying more than one period ahead is refused;
 * a refund takes back only the period it paid for; students are reminded
 * once, three days before the end.
 */
class MembershipTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private GatewayAccount $paymob;

    private Course $course;

    private Bundle $bundle;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();

        $this->a = $this->academy('alpha');
        $this->paymob = $this->gatewayAccount($this->a);
        $this->course = $this->course($this->a, ['slug' => 'physics', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->bundle = $this->inTenant($this->a, function () {
            $bundle = Bundle::query()->create(['title' => 'الصف الثالث شهريًا', 'slug' => 'monthly', 'price_minor' => 20000, 'currency' => 'EGP', 'status' => 'published', 'published_at' => now(), 'access_days' => 30, 'renews' => true]);
            BundleItem::query()->create(['bundle_id' => $bundle->id, 'course_id' => $this->course->id, 'position' => 1]);

            return $bundle;
        });
        $this->student = User::factory()->create();
    }

    private function pay(int $transactionId): Order
    {
        $this->buy($this->a, $this->student, 'monthly', 'bundles')->assertStatus(409);
        $order = $this->latestOrder($this->a);
        $this->paymobCallback($this->paymob, $this->paymobTransaction($order, ['id' => $transactionId]))->assertOk();

        return $order;
    }

    private function paidUntil(): CarbonImmutable
    {
        return $this->inTenant($this->a, fn () => Enrollment::query()->sole()->expires_at);
    }

    public function test_each_payment_adds_a_period_from_where_access_ends(): void
    {
        $start = CarbonImmutable::now();
        $this->pay(70000001);
        $this->assertEqualsWithDelta($start->addDays(30)->getTimestamp(), $this->paidUntil()->getTimestamp(), 60);

        // Paying a second period at once would be more than one period ahead.
        $this->buy($this->a, $this->student, 'monthly', 'bundles')->assertSessionHasErrors('payment');
        $this->get($this->host($this->a, '/bundles/monthly'))->assertInertia(fn ($p) => $p
            ->where('enrolled', true)->where('membership.can_renew', false)->where('bundle.renews', true));

        // Renewing early, five days before the end, keeps those five days.
        $this->travel(25)->days();
        $this->get($this->host($this->a, '/bundles/monthly'))->assertInertia(fn ($p) => $p->where('membership.can_renew', true));
        $this->pay(70000002);
        $this->assertEqualsWithDelta($start->addDays(60)->getTimestamp(), $this->paidUntil()->getTimestamp(), 60);

        // Lapsed: the next payment starts from the day it is made.
        $this->travel(40)->days();
        $this->get($this->host($this->a, '/bundles/monthly'))->assertInertia(fn ($p) => $p->where('enrolled', false)->where('membership.can_renew', true));
        $this->assertFalse($this->inTenant($this->a, fn () => Enrollment::query()->sole()->grantsAccess()));
        $renewedAt = CarbonImmutable::now();
        $this->pay(70000003);
        $this->assertEqualsWithDelta($renewedAt->addDays(30)->getTimestamp(), $this->paidUntil()->getTimestamp(), 60);
        $this->assertTrue($this->inTenant($this->a, fn () => Enrollment::query()->sole()->grantsAccess()));
    }

    public function test_a_refund_takes_back_only_the_period_it_paid_for(): void
    {
        $start = CarbonImmutable::now();
        $this->pay(70000001);
        $this->travel(26)->days();
        $renewal = $this->pay(70000002);

        $this->inTenant($this->a, fn () => app(Fulfilment::class)->revoke($renewal->fresh()));

        $this->assertEqualsWithDelta($start->addDays(30)->getTimestamp(), $this->paidUntil()->getTimestamp(), 60);
        $this->assertTrue($this->inTenant($this->a, fn () => Enrollment::query()->sole()->grantsAccess()));
    }

    public function test_students_are_reminded_once_three_days_before_the_end(): void
    {
        $this->pay(70000001);

        $this->artisan('m3een:membership-reminders')->assertSuccessful();
        $this->assertSame(0, $this->inTenant($this->a, fn () => Notification::query()->where('type', 'membership_ending')->count()));

        $this->travel(28)->days();
        $this->artisan('m3een:membership-reminders')->assertSuccessful();
        $this->artisan('m3een:membership-reminders')->assertSuccessful();
        $this->inTenant($this->a, function () {
            $this->assertSame(1, Notification::query()->where('type', 'membership_ending')->count());
            $this->assertSame('/bundles/monthly', Notification::query()->where('type', 'membership_ending')->sole()->url);
        });

        // Renewing clears the reminder, so the next period gets its own.
        $this->pay(70000002);
        $this->assertNull($this->inTenant($this->a, fn () => Enrollment::query()->sole()->renewal_reminded_at));
        $this->travel(30)->days();
        $this->artisan('m3een:membership-reminders')->assertSuccessful();
        $this->assertSame(2, $this->inTenant($this->a, fn () => Notification::query()->where('type', 'membership_ending')->count()));
    }

    public function test_a_membership_needs_a_period_and_a_price(): void
    {
        $this->actingAs($this->ownerOf($this->a));
        $base = ['title' => 'Monthly', 'slug' => 'monthly', 'currency' => 'EGP', 'course_ids' => [$this->course->id], 'renews' => '1'];

        $this->put($this->host($this->a, "/manage/bundles/{$this->bundle->id}"), [...$base, 'price' => '200', 'access_days' => ''])->assertSessionHasErrors('access_days');
        $this->put($this->host($this->a, "/manage/bundles/{$this->bundle->id}"), [...$base, 'price' => '0', 'access_days' => '30'])->assertSessionHasErrors('renews');
        $this->put($this->host($this->a, "/manage/bundles/{$this->bundle->id}"), [...$base, 'price' => '250', 'access_days' => '30'])->assertSessionHasNoErrors();
        $this->put($this->host($this->a, "/manage/bundles/{$this->bundle->id}"), [...$base, 'renews' => '0', 'price' => '250', 'access_days' => ''])->assertSessionHasNoErrors();
        $this->assertFalse($this->inTenant($this->a, fn () => $this->bundle->fresh()->renews));
    }
}
