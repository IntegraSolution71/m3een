<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Models\WeeklySummary;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Ai\Providers\FakeAiProvider;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The weekly AI summary for parents: off unless the academy turns it on,
 * written from the week's facts without the child's name, saved once per
 * week, shown on the parent's page and announced to the parent.
 */
class ParentWeeklySummaryTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Course $course;

    private User $student;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
        $this->course = $this->course($this->a, ['title' => 'Maths'], lessons: 2);
        $this->student = $this->member($this->a, 'student');
        $this->student->forceFill(['name' => 'Amal Hassan'])->save();
        $this->enroll($this->a, $this->course, $this->student);
        $this->parent = $this->member($this->a, 'parent');
        $this->inTenant($this->a, fn () => GuardianLink::query()->create([
            'parent_membership_id' => $this->membershipOf($this->a, $this->parent)->id,
            'student_membership_id' => $this->membershipOf($this->a, $this->student)->id,
            'verified_at' => now(),
        ]));
    }

    public function test_nothing_is_written_until_the_academy_turns_it_on(): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['ai_enabled' => true])->save());

        $this->artisan('m3een:parent-summaries')->assertSuccessful();

        $this->assertSame([], $this->fake()->prompts);
        $this->inTenant($this->a, fn () => $this->assertSame(0, WeeklySummary::query()->count()));
    }

    public function test_the_summary_is_written_once_a_week_and_shown_to_the_parent(): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['ai_enabled' => true, 'ai_parent_summaries' => true])->save());
        $this->fake()->queue(new AiReply('ابنك بدأ كورس الرياضيات هذا الأسبوع.', 'claude-haiku-5-5', 400, 80));

        $this->artisan('m3een:parent-summaries')->assertSuccessful();

        $prompt = $this->fake()->prompts[0];
        $this->assertSame('fast', $prompt->tier);
        $facts = json_decode($prompt->messages[0]['content'], true);
        $this->assertSame('Maths', $facts['courses'][0]['course']);
        $this->assertStringNotContainsString('Amal', $prompt->messages[0]['content']);

        $this->inTenant($this->a, function () {
            $this->assertSame('ابنك بدأ كورس الرياضيات هذا الأسبوع.', WeeklySummary::query()->sole()->summary);
            $this->assertSame('parent_summary', AiRequest::query()->sole()->feature);
            $note = Notification::query()->where('type', 'child_weekly_summary')->sole();
            $this->assertSame('Amal Hassan', $note->data['child']);
            $this->assertSame($this->membershipOf($this->a, $this->parent)->id, $note->membership_id);
        });

        // A rerun in the same week writes nothing more.
        $this->artisan('m3een:parent-summaries')->assertSuccessful();
        $this->assertCount(1, $this->fake()->prompts);

        $childId = $this->membershipOf($this->a, $this->student)->id;
        $this->actingAs($this->parent)->get($this->host($this->a, "/children/{$childId}"))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('weeklySummary.summary', 'ابنك بدأ كورس الرياضيات هذا الأسبوع.'));
    }

    public function test_owners_turn_it_on_from_the_ai_page(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->put($this->host($this->a, '/manage/ai'), ['enabled' => true, 'student_daily_cap' => 30, 'parent_summaries' => true])
            ->assertSessionHas('status', 'ai-settings-saved');
        $this->inTenant($this->a, fn () => $this->assertTrue(AcademySettings::current()->ai_parent_summaries));
        $this->get($this->host($this->a, '/manage/ai'))->assertInertia(fn (AssertableInertia $p) => $p->where('parentSummaries', true));
    }

    private function fake(): FakeAiProvider
    {
        $provider = app(AiProvider::class);
        $this->assertInstanceOf(FakeAiProvider::class, $provider);

        return $provider;
    }
}
