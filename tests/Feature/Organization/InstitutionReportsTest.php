<?php

namespace Tests\Feature\Organization;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Institutional reports (phase 7): learning figures per branch, money per
 * branch and per month, and the CSV export. Branch managers see only
 * their branches; finance needs a financial role; the export needs the
 * advanced reports feature on the plan.
 */
class InstitutionReportsTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->academy('alpha');
    }

    public function test_learning_report_by_branch(): void
    {
        $north = $this->branch($this->a, ['name' => ['en' => 'North']]);
        $south = $this->branch($this->a, ['name' => ['en' => 'South']]);
        $northCourse = $this->course($this->a, ['branch_id' => $north->id]);
        $this->course($this->a, ['branch_id' => $south->id]);
        $this->course($this->a, ['branch_id' => $south->id, 'status' => 'draft', 'published_at' => null]);
        $this->enroll($this->a, $northCourse, $this->member($this->a, 'student'));

        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->get($this->host($this->a, '/manage/reports'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/reports')
                ->where('rows.'.$north->id.'.courses', 1)
                ->where('rows.'.$north->id.'.enrollments', 1)
                ->where('rows.'.$south->id.'.courses', 2)
                ->where('rows.'.$south->id.'.published', 1)
                ->has('branches', 2)
                ->whereNot('revenue', null));

        $manager = $this->member($this->a, 'branch_manager', User::factory()->withTwoFactor()->create(), $north->id);
        $this->actingAs($manager)->get($this->host($this->a, '/manage/reports'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('branches', 1)->where('branches.0.id', $north->id)->missing('rows.'.$south->id)->where('revenue', null));

        $teacher = $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create());
        $this->actingAs($teacher)->get($this->host($this->a, '/manage/reports'))->assertForbidden();
    }

    public function test_finance_page_and_export_follow_role_and_plan(): void
    {
        $owner = $this->ownerOf($this->a);
        $manager = $this->member($this->a, 'branch_manager', User::factory()->withTwoFactor()->create(), $this->branch($this->a)->id);

        $this->actingAs($manager)->get($this->host($this->a, '/manage/finance'))->assertForbidden();
        $this->actingAs($owner)->get($this->host($this->a, '/manage/finance'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/finance')->where('canExport', false)->has('waiting'));

        // The trial has no advanced reports.
        $this->actingAs($owner)->get($this->host($this->a, '/manage/finance/export'))->assertSessionHasErrors('billing');

        $this->onPlan($this->a, 'professional');
        $accountant = $this->member($this->a, 'accountant', User::factory()->withTwoFactor()->create());
        $response = $this->actingAs($accountant)->get($this->host($this->a, '/manage/finance/export'));
        $response->assertOk();
        $this->assertStringContainsString('branch,currency,orders,paid,refunded,net', $response->streamedContent());
        $this->assertSame(1, $this->inTenant($this->a, fn () => AuditLog::query()->where('action', 'reports.finance_exported')->count()));
    }
}
