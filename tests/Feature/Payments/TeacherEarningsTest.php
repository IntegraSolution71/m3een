<?php

namespace Tests\Feature\Payments;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\OrderItem;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Teacher earnings: finance staff set each teacher's share per course and
 * see what each earned from paid orders (after discounts and refunds, by
 * line price); teachers see their own; others cannot.
 */
class TeacherEarningsTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_shares_and_the_earnings_report(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $teacher = $this->member($a, 'teaching_assistant');
        $algebra = $this->course($a, ['slug' => 'algebra', 'price_minor' => 20000]);
        $physics = $this->course($a, ['slug' => 'physics', 'price_minor' => 10000]);
        $teacherMembership = $this->membershipOf($a, $teacher);
        $instructor = $this->inTenant($a, fn () => CourseInstructor::query()->create(['course_id' => $algebra->id, 'membership_id' => $teacherMembership->id, 'role' => 'lead']));
        $studentUser = $this->member($a, 'student');
        $student = $this->membershipOf($a, $studentUser)->id;

        // Algebra with a 50 EGP coupon, paid in full.
        $this->paid($a, $student, [[$algebra, 20000]], discount: 5000, refunded: 0, paidAt: now()->subDays(3));
        // Algebra and physics together, 60 EGP refunded: lines share what was kept.
        $this->paid($a, $student, [[$algebra, 20000], [$physics, 10000]], discount: 0, refunded: 6000, paidAt: now()->subDays(2));
        // Last month, and an unpaid order: not counted.
        $this->paid($a, $student, [[$algebra, 20000]], discount: 0, refunded: 0, paidAt: now()->subMonths(2));
        $this->paid($a, $student, [[$algebra, 20000]], discount: 0, refunded: 0, paidAt: null);

        $this->actingAs($owner)->put($this->host($a, "/manage/teacher-earnings/shares/{$instructor->id}"), ['percent' => '30'])->assertSessionHasNoErrors();

        // Basis: 150.00 + 240.00 × 200/300 = 150.00 + 160.00 = 310.00; 30% = 93.00.
        $this->get($this->host($a, '/manage/teacher-earnings'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('manage/teacher-earnings')
            ->has('teachers', 1)
            ->where('teachers.0.membership_id', $teacherMembership->id)
            ->where('teachers.0.courses.0.sold', 2)
            ->where('teachers.0.courses.0.basis', 31000)
            ->where('teachers.0.totals.0.earned', 9300));

        $csv = $this->get($this->host($a, '/manage/teacher-earnings.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('EGP,30.00,2,310.00,93.00', $csv);

        // The teacher sees their own, and has the menu item.
        $this->actingAs($teacher)->get($this->host($a, '/my-earnings'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('my-earnings')->where('totals.0.earned', 9300)->where('auth.membership.hasEarnings', true));
        $this->get($this->host($a, '/manage/teacher-earnings'))->assertForbidden();
        $this->put($this->host($a, "/manage/teacher-earnings/shares/{$instructor->id}"), ['percent' => '90'])->assertForbidden();

        // A student has no earnings page.
        $this->actingAs($studentUser)->get($this->host($a, '/my-earnings'))->assertNotFound();
        $this->travelBack();
    }

    public function test_shares_on_one_course_cannot_pass_100_percent(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $course = $this->course($a);
        [$one, $two] = $this->inTenant($a, fn () => [
            CourseInstructor::query()->create(['course_id' => $course->id, 'membership_id' => $this->membershipOf($a, $this->member($a, 'teaching_assistant'))->id, 'role' => 'lead']),
            CourseInstructor::query()->create(['course_id' => $course->id, 'membership_id' => $this->membershipOf($a, $this->member($a, 'teaching_assistant'))->id, 'role' => 'assistant']),
        ]);

        $this->actingAs($owner)->put($this->host($a, "/manage/teacher-earnings/shares/{$one->id}"), ['percent' => '70'])->assertSessionHasNoErrors();
        $this->put($this->host($a, "/manage/teacher-earnings/shares/{$two->id}"), ['percent' => '40'])->assertSessionHasErrors('percent');
        $this->put($this->host($a, "/manage/teacher-earnings/shares/{$two->id}"), ['percent' => '30'])->assertSessionHasNoErrors();
        $this->put($this->host($a, "/manage/teacher-earnings/shares/{$one->id}"), ['percent' => '12.345'])->assertSessionHasErrors('percent');
        $this->put($this->host($a, "/manage/teacher-earnings/shares/{$one->id}"), ['percent' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->inTenant($a, fn () => $one->fresh()->revenue_share_percent));

        // Another academy's owner cannot touch it.
        $b = $this->academy('bravo');
        $this->actingAs($this->ownerOf($b))->put($this->host($b, "/manage/teacher-earnings/shares/{$two->id}"), ['percent' => '1'])->assertNotFound();
    }

    /** @param  list<array{0: Course, 1: int}>  $lines */
    private function paid(Tenant $tenant, string $student, array $lines, int $discount, int $refunded, mixed $paidAt): void
    {
        $this->inTenant($tenant, function () use ($student, $lines, $discount, $refunded, $paidAt) {
            $subtotal = array_sum(array_column($lines, 1));
            $total = $subtotal - $discount;
            $order = Order::query()->create([
                'number' => 'M'.strtoupper(substr(md5(uniqid('', true)), 0, 9)),
                'student_membership_id' => $student,
                'status' => $paidAt === null ? Order::PENDING : ($refunded > 0 ? Order::PARTIALLY_REFUNDED : Order::PAID),
                'subtotal_minor' => $subtotal, 'discount_minor' => $discount, 'total_minor' => $total, 'currency' => 'EGP',
                'paid_minor' => $paidAt === null ? 0 : $total, 'refunded_minor' => $refunded, 'paid_at' => $paidAt,
            ]);
            foreach ($lines as [$course, $price]) {
                OrderItem::query()->create([
                    'order_id' => $order->id, 'item_type' => 'course', 'course_id' => $course->id, 'title' => $course->title,
                    'unit_price_minor' => $price, 'quantity' => 1, 'total_minor' => $price,
                ]);
            }
        });
    }
}
