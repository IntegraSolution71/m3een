<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Ai\Providers\FakeAiProvider;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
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
 * AI question drafts in a question bank: generated from a lesson's text,
 * checked against the bank's rules, kept for the teacher to add or drop,
 * and never shown when AI is off.
 */
class AiQuestionGenerationTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private User $owner;

    private Course $course;

    private QuestionBank $bank;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
        $this->owner = $this->ownerOf($this->a);
        $this->course = $this->course($this->a, ['title' => 'Biology'], lessons: 1);
        $this->inTenant($this->a, function () {
            $this->bank = QuestionBank::query()->create(['course_id' => $this->course->id, 'title' => 'Cells']);
            $this->lesson = Lesson::query()->where('course_id', $this->course->id)->sole();
            $this->lesson->forceFill(['body' => '<p>'.str_repeat('الخلية هي وحدة بناء الكائن الحي. ', 10).'</p><p>للتواصل: teacher@example.com</p>'])->save();
        });
    }

    public function test_the_bank_hides_ai_until_the_academy_turns_it_on(): void
    {
        $this->actingAs($this->owner)->get($this->bankUrl())->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('ai.available', false)
                ->where('ai.reason', 'turned_off')
                ->has('ai.lessons', 1));

        $this->post($this->bankUrl('/ai'), $this->form())->assertSessionHas('status', 'ai-unavailable-turned_off');
    }

    public function test_drafts_come_from_the_lesson_and_bad_ones_are_dropped(): void
    {
        $this->turnOn();
        $this->fake()->queue(new AiReply((string) json_encode(['questions' => [
            ['type' => 'single', 'body' => 'ما وحدة بناء الكائن الحي؟', 'options' => [
                ['text' => 'الخلية', 'is_correct' => true], ['text' => 'الذرة', 'is_correct' => false], ['text' => 'النسيج', 'is_correct' => false],
            ], 'correct' => '', 'accepted_answers' => [], 'explanation' => 'كما في الدرس.'],
            ['type' => 'true_false', 'body' => 'الخلية وحدة بناء الكائن الحي.', 'options' => [], 'correct' => 'true', 'accepted_answers' => [], 'explanation' => ''],
            // Two right answers in a single-answer question: dropped.
            ['type' => 'single', 'body' => 'Broken', 'options' => [
                ['text' => 'a', 'is_correct' => true], ['text' => 'b', 'is_correct' => true],
            ], 'correct' => '', 'accepted_answers' => [], 'explanation' => ''],
            // A type the teacher did not ask for: dropped.
            ['type' => 'short', 'body' => 'Short?', 'options' => [], 'correct' => '', 'accepted_answers' => ['x'], 'explanation' => ''],
        ]]), 'claude-sonnet-5-5', 3000, 1500));

        $this->actingAs($this->owner)->post($this->bankUrl('/ai'), $this->form(['topic' => ' Cells ']))
            ->assertSessionHas('status', 'ai-drafts-ready');

        // The prompt carries the lesson text without HTML or the e-mail address.
        $prompt = $this->fake()->prompts[0];
        $this->assertNotNull($prompt->schema);
        $content = $prompt->messages[0]['content'];
        $this->assertStringContainsString('الخلية هي وحدة بناء الكائن الحي.', $content);
        $this->assertStringContainsString('[email]', $content);
        $this->assertStringNotContainsString('teacher@example.com', $content);
        $this->assertStringNotContainsString('<p>', $content);
        $this->assertStringContainsString('Language: Arabic.', $content);

        $this->get($this->bankUrl())->assertInertia(fn (AssertableInertia $p) => $p
            ->where('ai.available', true)
            ->has('ai.drafts', 2)
            ->where('ai.drafts.0.type', 'single')
            ->where('ai.drafts.0.topic', 'Cells')
            ->where('ai.drafts.1.correct', 'true'));

        $this->inTenant($this->a, function () {
            $this->assertSame(0, Question::query()->count());
            $log = AiRequest::query()->sole();
            $this->assertSame('question_generation', $log->feature);
            $this->assertSame($this->membershipOf($this->a, $this->owner)->id, $log->membership_id);
        });

        // Add the first, drop the other.
        $this->post($this->bankUrl('/ai/0'))->assertSessionHas('status', 'question-added');
        $this->delete($this->bankUrl('/ai/0'));
        $this->get($this->bankUrl())->assertInertia(fn (AssertableInertia $p) => $p->has('ai.drafts', 0)->has('questions', 1));

        $this->inTenant($this->a, function () {
            $question = Question::query()->with('options')->sole();
            $this->assertSame('ما وحدة بناء الكائن الحي؟', $question->body);
            $this->assertSame('Cells', $question->topic);
            $this->assertSame(['الخلية'], $question->options->where('is_correct', true)->pluck('text')->values()->all());
        });
        $this->post($this->bankUrl('/ai/0'))->assertNotFound();
    }

    public function test_input_is_checked_and_other_people_are_refused(): void
    {
        $this->turnOn();
        $this->actingAs($this->owner)->post($this->bankUrl('/ai'), $this->form(['lesson_id' => null, 'text' => 'Too short']))->assertSessionHasErrors('text');
        $this->post($this->bankUrl('/ai'), $this->form(['count' => 11, 'types' => ['essay']]))->assertSessionHasErrors(['count', 'types.0']);

        $this->inTenant($this->a, fn () => $this->lesson->forceFill(['body' => '<p>Short</p>'])->save());
        $this->post($this->bankUrl('/ai'), $this->form())->assertSessionHasErrors('lesson_id');

        $student = $this->member($this->a, 'student');
        $this->actingAs($student)->post($this->bankUrl('/ai'), $this->form())->assertForbidden();
        $this->inTenant($this->a, fn () => $this->assertSame(0, AiRequest::query()->count()));
    }

    public function test_an_empty_or_refused_reply_saves_nothing(): void
    {
        $this->turnOn();
        $this->fake()->queue(
            new AiReply('{"questions": []}', 'claude-sonnet-5-5', 100, 10),
            new AiReply('', 'claude-sonnet-5-5', 100, 0, refused: true),
        );

        $this->actingAs($this->owner)->post($this->bankUrl('/ai'), $this->form())->assertSessionHas('status', 'ai-generate-empty');
        $this->post($this->bankUrl('/ai'), $this->form())->assertSessionHas('status', 'ai-generate-failed');
        $this->get($this->bankUrl())->assertInertia(fn (AssertableInertia $p) => $p->has('ai.drafts', 0));
    }

    private function bankUrl(string $suffix = ''): string
    {
        return $this->host($this->a, "/manage/courses/{$this->course->id}/banks/{$this->bank->id}{$suffix}");
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'lesson_id' => $this->lesson->id,
            'count' => 3,
            'types' => ['single', 'true_false'],
            'language' => 'ar',
            'level' => 'medium',
            ...$overrides,
        ];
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
