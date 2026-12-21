<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Ai\Providers\FakeAiProvider;
use App\Modules\Ai\Services\AiCredits;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Services\PromptScrubber;
use App\Modules\Billing\Models\EntitlementOverride;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The AI foundation: opt-in per academy, plan entitlement and monthly
 * credits, the students' daily cap, the usage log without prompt text, the
 * settings page, and that one academy's usage never counts for another.
 */
class AiFoundationTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
        $this->owner = $this->ownerOf($this->a);
    }

    public function test_ai_is_off_until_the_academy_turns_it_on(): void
    {
        $this->actingAs($this->owner)->get($this->host($this->a, '/manage/ai'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('manage/ai')
                ->where('status.available', false)
                ->where('status.reason', 'turned_off')
                // No subscription: the trial plan's draft allowance.
                ->where('status.credits_limit', 50)
                ->where('status.credits_used', 0)
                ->where('status.student_daily_cap', 30));

        $this->inTenant($this->a, function () {
            try {
                app(AiGateway::class)->run('test', AiPrompt::ask('System', 'Hi'));
                $this->fail('AI ran while turned off.');
            } catch (AiUnavailable $e) {
                $this->assertSame('turned_off', $e->reason);
            }
            $this->assertSame(0, AiRequest::query()->count());
        });

        $this->put($this->host($this->a, '/manage/ai'), ['enabled' => true, 'student_daily_cap' => 300])->assertSessionHasErrors('student_daily_cap');
        $this->put($this->host($this->a, '/manage/ai'), ['enabled' => true, 'student_daily_cap' => 10])->assertSessionHasNoErrors();
        $this->get($this->host($this->a, '/manage/ai'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('status.available', true)
            ->where('status.reason', null)
            ->where('status.student_daily_cap', 10));
    }

    public function test_only_settings_managers_see_the_page(): void
    {
        $student = $this->member($this->a, 'student');
        $this->actingAs($student)->get($this->host($this->a, '/manage/ai'))->assertForbidden();
        $this->put($this->host($this->a, '/manage/ai'), ['enabled' => true, 'student_daily_cap' => 10])->assertForbidden();
        $this->post($this->host($this->a, '/manage/ai/test'))->assertForbidden();
    }

    public function test_a_call_is_logged_with_credits_but_never_the_text(): void
    {
        $this->turnOn();
        $this->fake()->queue(new AiReply('OK', 'claude-sonnet-5-5', 1000, 500, cacheReadTokens: 10_000, cacheWriteTokens: 2000));

        $this->actingAs($this->owner)->post($this->host($this->a, '/manage/ai/test'))->assertSessionHas('status', 'ai-test-ok');

        $this->inTenant($this->a, function () {
            $row = AiRequest::query()->sole();
            $this->assertSame('test', $row->feature);
            $this->assertSame('ok', $row->status);
            $this->assertSame($this->membershipOf($this->a, $this->owner)->id, $row->membership_id);
            // (1000 x 2 + 500 x 10 + 10000 x 0.10 + 2000 x 2.50) / 1M = 0.013 US$ = 1.3 credits.
            $this->assertEqualsWithDelta(1.3, $row->credits, 0.0001);
            $this->assertArrayNotHasKey('prompt', $row->getAttributes());
        });
        // The connection check runs on the fast model.
        $this->assertSame('claude-haiku-5-5', $this->fake()->prompts[0]->model());

        $this->get($this->host($this->a, '/manage/ai'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('status.credits_used', 2)
            ->where('usage.0.feature', 'test')
            ->where('usage.0.calls', 1));
    }

    public function test_monthly_credits_and_plan_entitlement_are_enforced(): void
    {
        $this->turnOn();
        $this->inTenant($this->a, function () {
            EntitlementOverride::query()->create(['key' => 'ai_credits_per_month', 'value' => 1, 'reason' => 'test']);
            app(Entitlements::class)->forget();
            $gateway = app(AiGateway::class);

            // 2,000 output tokens on Sonnet = US$0.02 = 2 credits: past the limit of 1.
            $this->fake()->queue(new AiReply('Long', 'claude-sonnet-5-5', 0, 2000));
            $gateway->run('question_generation', AiPrompt::ask('System', 'Write questions'));
            $this->assertSame('no_credits', $this->reasonOf(fn () => $gateway->run('question_generation', AiPrompt::ask('System', 'More'))));

            EntitlementOverride::query()->create(['key' => 'ai_features', 'value' => 0, 'reason' => 'test']);
            $this->assertSame('not_in_plan', app(AiGateway::class)->status()['reason']);
        });
    }

    public function test_students_have_a_daily_cap_and_failures_cost_nothing(): void
    {
        $this->turnOn(cap: 2);
        $student = $this->member($this->a, 'student');

        $this->inTenant($this->a, function () use ($student) {
            $gateway = app(AiGateway::class);
            $me = $this->membershipOf($this->a, $student);

            $this->fake()->queue(new AiFailed('overloaded'));
            try {
                $gateway->run('study_assistant', AiPrompt::ask('System', 'Q1'), $me);
                $this->fail('Expected the provider failure.');
            } catch (AiFailed $e) {
                $this->assertSame('overloaded', $e->reason);
            }
            $failed = AiRequest::query()->sole();
            $this->assertSame('error', $failed->status);
            $this->assertSame('overloaded', $failed->error);
            $this->assertSame(0.0, $failed->credits);

            // The failed call does not count towards the cap of 2.
            $gateway->run('study_assistant', AiPrompt::ask('System', 'Q1'), $me);
            $gateway->run('study_assistant', AiPrompt::ask('System', 'Q2'), $me);
            $this->assertSame('daily_cap', $this->reasonOf(fn () => $gateway->run('study_assistant', AiPrompt::ask('System', 'Q3'), $me)));

            // Tomorrow the student may ask again.
            $this->travel(1)->days();
            $gateway->run('study_assistant', AiPrompt::ask('System', 'Q4'), $me);
            $this->travelBack();
        });
    }

    public function test_no_provider_means_not_configured(): void
    {
        config(['m3een.ai.provider' => 'none']);
        $this->app->forgetScopedInstances();
        $this->turnOn();

        $this->actingAs($this->owner)->get($this->host($this->a, '/manage/ai'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('status.reason', 'not_configured'));
    }

    public function test_one_academys_usage_does_not_count_for_another(): void
    {
        $this->turnOn();
        $this->inTenant($this->a, fn () => app(AiGateway::class)->run('test', AiPrompt::ask('System', 'Hi')));

        $b = $this->academy('bravo');
        $this->actingAs($this->ownerOf($b))->get($this->host($b, '/manage/ai'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('status.credits_used', 0)->has('usage', 0));
        $this->inTenant($b, fn () => $this->assertSame(0, AiRequest::query()->count()));
    }

    public function test_credit_maths_and_scrubbing(): void
    {
        $credits = new AiCredits;
        // Haiku 5.5: (10,000 x 0.10 + 1,000 x 0.50) / 1M = US$0.0015 = 0.15 credits.
        $this->assertEqualsWithDelta(0.15, $credits->of(new AiReply('', 'claude-haiku-5-5', 10_000, 1000)), 0.0001);
        // Unknown model: priced as the default (Sonnet 5.5).
        $this->assertEqualsWithDelta(0.7, $credits->of(new AiReply('', 'claude-unknown', 1000, 500)), 0.0001);

        $this->assertSame(
            'Call [phone] or [email] on 2026-12-21, page 120.',
            PromptScrubber::clean('Call +20 100 123 4567 or student@example.com on 2026-12-21, page 120.'),
        );
        $this->assertSame('رقمي [phone]', PromptScrubber::clean('رقمي ٠١٠٠١٢٣٤٥٦٧'));
    }

    private function turnOn(int $cap = 30): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['ai_enabled' => true, 'ai_student_daily_cap' => $cap])->save());
    }

    private function fake(): FakeAiProvider
    {
        $provider = app(AiProvider::class);
        $this->assertInstanceOf(FakeAiProvider::class, $provider);

        return $provider;
    }

    private function reasonOf(callable $call): ?string
    {
        try {
            $call();
        } catch (AiUnavailable $e) {
            return $e->reason;
        }

        return null;
    }
}
