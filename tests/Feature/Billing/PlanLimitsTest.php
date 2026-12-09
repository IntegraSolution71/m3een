<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Modules\Billing\Exceptions\LimitReached;
use App\Modules\Billing\Services\BillingAdmin;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\EnrollmentService;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Plan limits and features (project instructions §9 "configurable
 * limits"). Reaching a limit blocks only the next addition; nothing that
 * exists is removed, and a paid order always enrolls.
 */
class PlanLimitsTest extends TestCase
{
    use CreatesBilling, CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_the_trial_allows_three_published_courses(): void
    {
        $a = $this->academy('alpha');
        foreach (range(1, 3) as $n) {
            $this->course($a, ['slug' => "c{$n}"]);
        }
        $draft = $this->course($a, ['slug' => 'draft', 'status' => 'draft', 'published_at' => null]);
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->put($this->host($a, "/manage/courses/{$draft->id}/status"), ['status' => 'published'])
            ->assertRedirect()
            ->assertSessionHasErrors('billing');
        $this->assertSame('draft', $this->inTenant($a, fn () => Course::query()->whereKey($draft->id)->value('status')));

        // Basic allows 15.
        $this->onPlan($a, 'basic');
        $this->actingAs($owner)->put($this->host($a, "/manage/courses/{$draft->id}/status"), ['status' => 'published'])
            ->assertSessionHasNoErrors();
        $this->assertSame('published', $this->inTenant($a, fn () => Course::query()->whereKey($draft->id)->value('status')));
    }

    public function test_the_active_student_limit_blocks_manual_enrollment_but_never_a_paid_order(): void
    {
        $a = $this->academy('alpha');
        $this->override($a, 'max_active_students', 1);
        $c1 = $this->course($a, ['slug' => 'one']);
        $c2 = $this->course($a, ['slug' => 'two']);
        $first = $this->member($a, 'student');
        $second = $this->member($a, 'student');

        $this->enroll($a, $c1, $first);
        // The same student in a second course is not a new active student.
        $this->enroll($a, $c2, $first);

        try {
            $this->enroll($a, $c1, $second);
            $this->fail('The second active student was enrolled.');
        } catch (LimitReached $e) {
            $this->assertSame('max_active_students', $e->key);
            $this->assertSame(1, $e->limit);
        }

        // A paid order always enrolls: the money is already in.
        $this->inTenant($a, fn () => app(EnrollmentService::class)
            ->enroll($c1, $this->membershipOf($a, $second), 'order'));
        $this->assertSame(3, $this->inTenant($a, fn () => Enrollment::query()->count()));

        // Usage is shown, with the limit reached.
        $this->actingAs($this->ownerOf($a))->get($this->host($a, '/manage/billing'))
            ->assertInertia(fn ($p) => $p->where('usage.0.key', 'max_active_students')
                ->where('usage.0.used', 2)
                ->where('usage.0.limit', 1)
                ->where('usage.0.full', true));
    }

    public function test_buying_a_course_is_refused_once_the_student_limit_is_full(): void
    {
        $this->fakePaymob();
        $a = $this->academy('alpha');
        $this->gatewayAccount($a);
        $this->course($a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->override($a, 'max_active_students', 0);

        $this->buy($a, User::factory()->create(), 'algebra')->assertSessionHasErrors('billing');
    }

    public function test_custom_domains_need_a_plan_that_includes_them(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->post($this->host($a, '/manage/domains'), ['host' => 'learn.example.com'])
            ->assertSessionHasErrors('host');

        $this->onPlan($a, 'professional');
        $this->actingAs($owner)->post($this->host($a, '/manage/domains'), ['host' => 'learn.example.com'])
            ->assertSessionHasNoErrors();
        // Professional includes one.
        $this->actingAs($owner)->post($this->host($a, '/manage/domains'), ['host' => 'second.example.com'])
            ->assertSessionHasErrors('host');
    }

    public function test_hiding_powered_by_m3een_is_a_professional_feature(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $form = ['name' => 'Alpha', 'primary_color' => '#1d4ed8', 'accent_color' => '#FACC15', 'heading_font' => 'cairo', 'body_font' => 'tajawal', 'social_links' => [], 'show_m3een_footer' => false];

        $this->actingAs($owner)->put($this->host($a, '/manage/branding'), $form)->assertSessionHasNoErrors();
        $this->assertTrue($this->inTenant($a, fn () => AcademySettings::query()->sole()->show_m3een_footer));
        $this->actingAs($owner)->get($this->host($a, '/manage/branding'))->assertInertia(fn ($p) => $p->where('canHideFooter', false));

        $this->onPlan($a, 'professional');
        $this->actingAs($owner)->put($this->host($a, '/manage/branding'), $form)->assertSessionHasNoErrors();
        $this->assertFalse($this->inTenant($a, fn () => AcademySettings::query()->sole()->show_m3een_footer));
    }

    public function test_exports_and_api_tokens_are_plan_features(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->get($this->host($a, '/manage/payments/export'))->assertSessionHasErrors('billing');
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->unix()])
            ->postJson($this->host($a, '/settings/api-tokens'), ['name' => 'Zapier'])
            ->assertForbidden()
            ->assertJsonPath('limit', 0);

        $this->onPlan($a, 'business');
        $this->actingAs($owner)->get($this->host($a, '/manage/payments/export'))->assertOk();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->unix()])
            ->postJson($this->host($a, '/settings/api-tokens'), ['name' => 'Zapier'])
            ->assertCreated();
    }

    public function test_live_sessions_per_month_and_storage_are_limited(): void
    {
        Storage::fake('local');
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $course = $this->course($a);
        $this->override($a, 'live_sessions_per_month', 0);
        $this->override($a, 'storage_gb', 0);

        $this->actingAs($owner)->post($this->host($a, '/manage/live'), [
            'audience' => 'course',
            'course_id' => $course->id,
            'provider' => 'link',
            'join_url' => 'https://meet.example.com/abc',
            'title' => 'Review',
            'starts_at' => now()->addDay()->toIso8601String(),
            'duration_minutes' => 60,
        ])->assertSessionHasErrors('billing');

        $this->actingAs($owner)
            ->post($this->host($a, '/manage/branding/logo'), ['file' => UploadedFile::fake()->image('logo.png', 400, 120)])
            ->assertSessionHasErrors('billing');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_unlimited_plan_value_is_unlimited(): void
    {
        $a = $this->onPlan($this->academy('alpha'), 'professional');

        $this->assertNull($this->limit($a, 'max_published_courses'));
        $this->assertTrue($this->inTenant($a, fn () => app(Entitlements::class)->allows('hide_powered_by')));
        $this->inTenant($a, fn () => app(Entitlements::class)->ensureRoom('max_published_courses', 10000));
    }

    public function test_an_override_replaces_the_plan_value_until_it_expires(): void
    {
        $a = $this->academy('alpha');
        $this->assertSame(3, $this->limit($a, 'max_published_courses'));

        $this->override($a, 'max_published_courses', null, now()->addDays(10)->toImmutable());
        $this->assertNull($this->limit($a, 'max_published_courses'));

        $this->travel(11)->days();
        $this->inTenant($a, fn () => app(Entitlements::class)->forget());
        $this->assertSame(3, $this->limit($a, 'max_published_courses'));
    }

    public function test_reaching_a_limit_by_api_answers_with_the_limit(): void
    {
        $a = $this->academy('alpha');
        $this->onPlan($a, 'business');
        $owner = $this->ownerOf($a);
        $token = $this->apiToken($a, $owner);
        $this->override($a, 'max_teachers', 1); // the owner is not a teacher; one seat left
        $first = $this->member($a, 'student');
        $second = $this->member($a, 'student');

        $this->withToken($token)->postJson($this->host($a, '/api/v1/members/'.$this->membershipOf($a, $first)->id.'/roles'), ['role' => 'teacher'])
            ->assertSuccessful();
        $this->withToken($token)->postJson($this->host($a, '/api/v1/members/'.$this->membershipOf($a, $second)->id.'/roles'), ['role' => 'teacher'])
            ->assertForbidden()
            ->assertJsonPath('limit', 1);
    }

    private function override(Tenant $tenant, string $key, ?int $value, ?CarbonImmutable $expires = null): void
    {
        $staffId = User::factory()->create()->id;
        $this->inTenant($tenant, fn () => app(BillingAdmin::class)->setOverride($key, $value, 'Test', $expires, $staffId));
    }

    private function limit(Tenant $tenant, string $key): ?int
    {
        return $this->inTenant($tenant, fn () => app(Entitlements::class)->limit($key));
    }
}
