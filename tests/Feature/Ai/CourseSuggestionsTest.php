<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Ai\Providers\FakeAiProvider;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Next-course suggestions: only listed courses the student is not enrolled
 * in, ids checked against the candidates, kept for a week, and empty when
 * the academy has no AI.
 */
class CourseSuggestionsTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private User $student;

    private Course $mine;

    private Course $next;

    private Course $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
        $this->mine = $this->course($this->a, ['title' => 'Algebra 1'], lessons: 1);
        $this->next = $this->course($this->a, ['title' => 'Algebra 2'], lessons: 1);
        $this->other = $this->course($this->a, ['title' => 'Drawing'], lessons: 1);
        $this->student = $this->member($this->a, 'student');
        $this->enroll($this->a, $this->mine, $this->student);
    }

    public function test_no_ai_means_no_suggestions(): void
    {
        $this->actingAs($this->student)->getJson($this->host($this->a, '/learn/suggestions'))
            ->assertOk()->assertExactJson(['suggestions' => []]);
        $this->assertSame([], $this->fake()->prompts);
    }

    public function test_suggestions_come_from_listed_courses_and_are_kept_for_a_week(): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['ai_enabled' => true])->save());
        $this->fake()->queue(new AiReply((string) json_encode(['suggestions' => [
            ['id' => $this->next->id, 'reason' => 'الخطوة التالية بعد الجبر 1.'],
            ['id' => $this->mine->id, 'reason' => 'already enrolled: dropped'],
            ['id' => '00000000-0000-0000-0000-000000000000', 'reason' => 'invented: dropped'],
        ]]), 'claude-haiku-5-5', 600, 60));

        $this->actingAs($this->student)->getJson($this->host($this->a, '/learn/suggestions'))
            ->assertOk()
            ->assertJsonCount(1, 'suggestions')
            ->assertJsonPath('suggestions.0.title', 'Algebra 2')
            ->assertJsonPath('suggestions.0.reason', 'الخطوة التالية بعد الجبر 1.');

        $facts = json_decode($this->fake()->prompts[0]->messages[0]['content'], true);
        $this->assertSame(['Algebra 2', 'Drawing'], collect($facts['candidates'])->pluck('title')->sort()->values()->all());
        $this->assertSame('Algebra 1', $facts['my_courses'][0]['title']);

        // The second visit uses the kept list: no new call.
        $this->getJson($this->host($this->a, '/learn/suggestions'))->assertJsonCount(1, 'suggestions');
        $this->assertCount(1, $this->fake()->prompts);
        $this->inTenant($this->a, fn () => $this->assertSame('course_suggestions', AiRequest::query()->sole()->feature));

        // A course that is no longer listed disappears from the kept list.
        $this->inTenant($this->a, fn () => Course::query()->whereKey($this->next->id)->update(['status' => 'draft']));
        $this->getJson($this->host($this->a, '/learn/suggestions'))->assertJsonCount(0, 'suggestions');
    }

    private function fake(): FakeAiProvider
    {
        $provider = app(AiProvider::class);
        $this->assertInstanceOf(FakeAiProvider::class, $provider);

        return $provider;
    }
}
