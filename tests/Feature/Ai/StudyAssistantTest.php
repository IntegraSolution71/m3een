<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Features\StudyAssistant;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Ai\Providers\FakeAiProvider;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The study assistant: answers from the lessons the student may open, keeps
 * the daily cap, stores no text, and is closed to people without access.
 */
class StudyAssistantTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Course $course;

    /** @var list<Lesson> */
    private array $lessons;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
        $this->course = $this->course($this->a, ['title' => 'Biology'], lessons: 2);
        $this->lessons = $this->inTenant($this->a, function () {
            $lessons = Lesson::query()->where('course_id', $this->course->id)->orderBy('position')->get()->all();
            $lessons[0]->forceFill(['body' => 'الخلية هي وحدة بناء الكائن الحي.', 'transcript' => 'شرح الميتوكوندريا في الفيديو.'])->save();
            // Not open yet: its text must not reach the model.
            $lessons[1]->forceFill(['body' => 'SECRET-LATER-LESSON', 'drip_after_days' => 30])->save();

            return $lessons;
        });
        $this->student = $this->member($this->a, 'student');
        $this->enroll($this->a, $this->course, $this->student);
    }

    public function test_the_lesson_page_hides_the_assistant_until_ai_is_on(): void
    {
        $this->actingAs($this->student)->get($this->learnUrl())->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('assistant', null));

        $this->turnOn();
        $this->get($this->learnUrl())->assertInertia(fn (AssertableInertia $p) => $p
            ->where('assistant.available', true)
            ->where('assistant.left', 30));
    }

    public function test_answers_come_from_open_lessons_and_no_text_is_stored(): void
    {
        $this->turnOn();
        $this->fake()->queue(new AiReply('الميتوكوندريا مذكورة في درس الخلية.', 'claude-sonnet-5-5', 2000, 100));

        $this->actingAs($this->student)->postJson($this->learnUrl('/assistant'), [
            'question' => 'ما هي الميتوكوندريا؟ رقمي 01001234567',
            'history' => [
                ['role' => 'assistant', 'content' => 'dropped: a history cannot start with the assistant'],
                ['role' => 'user', 'content' => 'ما الخلية؟'],
                ['role' => 'assistant', 'content' => 'وحدة البناء.'],
            ],
        ])->assertOk()->assertJson(['answer' => 'الميتوكوندريا مذكورة في درس الخلية.', 'left' => 29]);

        $prompt = $this->fake()->prompts[0];
        $this->assertStringContainsString('الخلية هي وحدة بناء', $prompt->system);
        $this->assertStringContainsString('شرح الميتوكوندريا', $prompt->system);
        $this->assertStringNotContainsString('SECRET-LATER-LESSON', $prompt->system);
        $this->assertSame(['user', 'assistant', 'user'], array_column($prompt->messages, 'role'));
        $this->assertStringNotContainsString('01001234567', $prompt->messages[2]['content']);

        $this->inTenant($this->a, function () {
            $log = AiRequest::query()->sole();
            $this->assertSame('study_assistant', $log->feature);
            $this->assertArrayNotHasKey('prompt', $log->getAttributes());
        });
    }

    public function test_the_daily_cap_stops_questions(): void
    {
        $this->turnOn();
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['ai_student_daily_cap' => 1])->save());
        $this->fake()->queue(new AiReply('جواب.', 'claude-sonnet-5-5', 100, 10));

        $this->actingAs($this->student)->postJson($this->learnUrl('/assistant'), ['question' => 'سؤال أول'])->assertOk()->assertJson(['left' => 0]);
        $this->postJson($this->learnUrl('/assistant'), ['question' => 'سؤال ثان'])->assertStatus(409)->assertJson(['error' => 'daily_cap']);
        $this->get($this->learnUrl())->assertInertia(fn (AssertableInertia $p) => $p
            ->where('assistant.available', false)
            ->where('assistant.reason', 'daily_cap'));
    }

    public function test_people_without_access_cannot_ask(): void
    {
        $this->turnOn();
        $outsider = $this->member($this->a, 'student');
        $this->actingAs($outsider)->postJson($this->learnUrl('/assistant'), ['question' => 'سؤال'])->assertNotFound();
        // A lesson the student cannot open yet.
        $this->actingAs($this->student)->postJson($this->learnUrl('/assistant', $this->lessons[1]), ['question' => 'سؤال'])->assertNotFound();
        $this->inTenant($this->a, fn () => $this->assertSame(0, AiRequest::query()->count()));
    }

    public function test_a_long_course_keeps_the_current_lesson_and_the_best_matches(): void
    {
        $this->inTenant($this->a, function () {
            $section = $this->course->sections()->firstOrFail();
            $ids = [];
            foreach (range(1, 4) as $i) {
                $lesson = Lesson::query()->create([
                    'course_id' => $this->course->id, 'section_id' => $section->id, 'title' => "L{$i}", 'type' => 'text', 'position' => 10 + $i,
                    'body' => ($i === 3 ? 'photosynthesis chlorophyll ' : 'filler ').str_repeat('x', 50_000),
                ]);
                $ids[] = $lesson->id;
            }

            $material = app(StudyAssistant::class)->material(Lesson::query()->findOrFail($ids[0]), $ids, 'what is photosynthesis');
            $this->assertStringContainsString('## Lesson: L1', $material);
            $this->assertStringContainsString('## Lesson: L3', $material);
            $this->assertStringNotContainsString('## Lesson: L4', $material);
            $this->assertLessThanOrEqual(StudyAssistant::MAX_MATERIAL_CHARS, mb_strlen($material));
        });
    }

    private function learnUrl(string $suffix = '', ?Lesson $lesson = null): string
    {
        $lesson ??= $this->lessons[0];

        return $this->host($this->a, "/learn/{$this->course->slug}/lessons/{$lesson->id}{$suffix}");
    }

    private function turnOn(): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['ai_enabled' => true])->save());
    }

    private function fake(): FakeAiProvider
    {
        $provider = app(AiProvider::class);
        $this->assertInstanceOf(FakeAiProvider::class, $provider);

        return $provider;
    }
}
