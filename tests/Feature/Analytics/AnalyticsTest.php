<?php

namespace Tests\Feature\Analytics;

use App\Models\User;
use App\Modules\Analytics\Services\PageViews;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Academy analytics (phase 8): totals, day-by-day figures and courses for
 * the academy or a manager's branches; money only for finance staff; the
 * CSV needs advanced reports on the plan.
 */
class AnalyticsTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->academy('alpha');
    }

    private function views(string $courseId, int $views, string $day): void
    {
        $this->inTenant($this->a, fn () => DB::table('page_views_daily')->insert([
            'tenant_id' => $this->a->id, 'subject' => 'course', 'subject_id' => $courseId, 'day' => $day, 'views' => $views,
        ]));
    }

    public function test_totals_days_and_courses_for_the_whole_academy(): void
    {
        $north = $this->branch($this->a);
        $algebra = $this->course($this->a, ['branch_id' => $north->id, 'title' => 'Algebra']);
        $this->course($this->a, ['title' => 'Quiet']);
        $this->views($algebra->id, 40, now()->toDateString());
        $this->views($algebra->id, 10, now()->subDays(2)->toDateString());
        $this->enroll($this->a, $algebra, $this->member($this->a, 'student'));
        $this->enroll($this->a, $algebra, $this->member($this->a, 'student'));

        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->get($this->host($this->a, '/manage/analytics'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/analytics')
                ->where('scope', 'academy')
                ->where('totals.visits', 50)
                ->where('totals.enrollments', 2)
                ->where('totals.new_students', 2)
                ->where('totals.conversion', 4)
                ->has('daily', 30)
                ->where('daily.29.visits', 40)
                ->where('daily.29.enrollments', 2)
                ->where('daily.27.visits', 10)
                ->has('courses', 1)
                ->where('courses.0.title', 'Algebra')
                ->where('courses.0.conversion', 4)
                ->whereNot('sales', null)
                ->whereNot('coupons', null)
                ->where('canExport', false));
    }

    public function test_branch_managers_see_their_branches_without_money_and_teachers_see_nothing(): void
    {
        $north = $this->branch($this->a);
        $south = $this->branch($this->a);
        $mine = $this->course($this->a, ['branch_id' => $north->id]);
        $theirs = $this->course($this->a, ['branch_id' => $south->id]);
        $this->views($mine->id, 5, now()->toDateString());
        $this->views($theirs->id, 7, now()->toDateString());
        $this->inTenant($this->a, fn () => app(PageViews::class));

        $manager = $this->member($this->a, 'branch_manager', User::factory()->withTwoFactor()->create(), $north->id);
        $this->actingAs($manager)->get($this->host($this->a, '/manage/analytics'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('scope', 'branches')
                ->where('totals.visits', 5)
                ->where('sales', null)
                ->where('coupons', null)
                ->where('links', null)
                ->where('courses.0.id', $mine->id)
                ->where('courses.0.revenue', null));

        $teacher = $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create());
        $this->actingAs($teacher)->get($this->host($this->a, '/manage/analytics'))->assertForbidden();
        $student = $this->member($this->a, 'student');
        $this->actingAs($student)->get($this->host($this->a, '/manage/analytics'))->assertForbidden();
    }

    public function test_sales_include_discounts_and_the_export_needs_advanced_reports(): void
    {
        $this->fakePaymob();
        $account = $this->gatewayAccount($this->a);
        $this->course($this->a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->buy($this->a, User::factory()->create(), 'algebra');
        $order = $this->latestOrder($this->a);
        $this->paymobCallback($account, $this->paymobTransaction($order))->assertOk();

        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->get($this->host($this->a, '/manage/analytics'))
            ->assertInertia(fn ($p) => $p->where('sales.0.currency', 'EGP')->where('sales.0.orders', 1)->where('sales.0.paid', 50000)->where('daily.29.orders', 1));

        $this->actingAs($owner)->get($this->host($this->a, '/manage/analytics/export'))->assertSessionHasErrors('billing');

        $this->onPlan($this->a, 'professional');
        $response = $this->actingAs($owner)->get($this->host($this->a, '/manage/analytics/export'));
        $response->assertOk();
        $this->assertStringStartsWith('day,visits,enrollments,paid_orders', $response->streamedContent());
        $this->assertSame(1, $this->inTenant($this->a, fn () => AuditLog::query()->where('action', 'analytics.exported')->count()));
    }
}
