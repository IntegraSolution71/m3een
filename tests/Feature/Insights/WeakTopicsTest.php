<?php

namespace Tests\Feature\Insights;

use App\Models\User;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Assessments\Services\QuestionBuilder;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Weak topics: questions carry a topic, mastery adds up the marks per
 * topic, the course page shows the class and the weak students, staff see
 * a student's weak topics, and parents only from released results.
 */
class WeakTopicsTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private User $owner;

    private Course $course;

    private QuestionBank $bank;

    private User $amal;

    private User $basma;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->academy('alpha');
        $this->owner = $this->ownerOf($this->a);
        $this->course = $this->course($this->a, ['slug' => 'maths', 'title' => 'Maths']);
        $this->amal = $this->member($this->a, 'student', User::factory()->create(['name' => 'Amal']));
        $this->basma = $this->member($this->a, 'student', User::factory()->create(['name' => 'Basma']));
        $this->enroll($this->a, $this->course, $this->amal);
        $this->enroll($this->a, $this->course, $this->basma);

        $this->bank = $this->inTenant($this->a, fn () => QuestionBank::query()->create(['course_id' => $this->course->id, 'title' => 'Bank']));
        $fractions = $this->questions('Fractions');
        $geometry = $this->questions('Geometry');
        $decimals = $this->questions('Decimals');

        $open = $this->assessment([...$fractions, ...$geometry], ['results_release' => 'immediate']);
        // Results not released yet: parents do not see these.
        $held = $this->assessment($decimals, ['results_release' => 'manual']);

        // Amal: fractions 0/3, geometry 3/3, decimals 0/3. Basma: fractions 2/3, geometry 1/3.
        $this->attempt($open, $this->amal, [...array_fill(0, 3, 0), ...array_fill(0, 3, 1)]);
        $this->attempt($open, $this->basma, [1, 1, 0, 1, 0, 0]);
        $this->attempt($held, $this->amal, [0, 0, 0]);
    }

    public function test_the_course_page_shows_class_mastery_and_weak_students(): void
    {
        $this->actingAs($this->owner)->get($this->host($this->a, "/manage/courses/{$this->course->id}/topics"))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('manage/courses/topics')
                ->has('topics', 3)
                // Weakest first: decimals 0/3, fractions 2/6 = 33%, geometry 4/6 = 67%.
                ->where('topics.0.topic', 'Decimals')
                ->where('topics.0.percent', 0)
                ->where('topics.1.topic', 'Fractions')
                ->where('topics.1.percent', 33)
                ->where('topics.1.answers', 6)
                ->where('topics.1.students', 2)
                ->where('topics.1.weak_students', 1)
                ->where('topics.2.topic', 'Geometry')
                ->where('topics.2.percent', 67)
                ->has('students', 2)
                // Most weak topics first.
                ->where('students.0.name', 'Amal')
                ->where('students.0.weak.0.topic', 'Decimals')
                ->where('students.0.weak.1.topic', 'Fractions')
                ->where('students.1.name', 'Basma')
                ->where('students.1.weak.0.topic', 'Geometry')
                ->where('students.1.weak.0.percent', 33));
    }

    public function test_only_course_staff_see_the_topics_page(): void
    {
        $this->actingAs($this->amal)->get($this->host($this->a, "/manage/courses/{$this->course->id}/topics"))->assertForbidden();

        $b = $this->academy('bravo');
        $this->actingAs($this->ownerOf($b))->get($this->host($b, "/manage/courses/{$this->course->id}/topics"))->assertNotFound();
    }

    public function test_staff_see_every_weak_topic_and_parents_only_released_ones(): void
    {
        $amal = $this->membershipOf($this->a, $this->amal);
        $this->actingAs($this->owner)->get($this->host($this->a, "/manage/students/{$amal->id}"))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->has('weak_topics', 2)
                ->where('weak_topics.0.topic', 'Decimals')
                ->where('weak_topics.0.course', 'Maths')
                ->where('weak_topics.1.topic', 'Fractions'));

        $parent = $this->member($this->a, 'parent');
        $this->inTenant($this->a, fn () => GuardianLink::query()->create([
            'parent_membership_id' => $this->membershipOf($this->a, $parent)->id,
            'student_membership_id' => $amal->id,
            'verified_at' => now(),
        ]));
        $this->actingAs($parent)->get($this->host($this->a, "/children/{$amal->id}"))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->has('weak_topics', 1)
                ->where('weak_topics.0.topic', 'Fractions')
                ->where('weak_topics.0.percent', 0));
    }

    public function test_the_question_bank_saves_a_tidy_topic(): void
    {
        $this->actingAs($this->owner)->post($this->host($this->a, "/manage/courses/{$this->course->id}/banks/{$this->bank->id}/questions"), [
            'type' => 'true_false', 'body' => 'Half is 0.5', 'points' => 1, 'correct' => 'true', 'topic' => '  Fractions   and  halves ',
        ])->assertSessionHasNoErrors();

        $this->inTenant($this->a, function () {
            $question = Question::query()->where('body', 'Half is 0.5')->sole();
            $this->assertSame('Fractions and halves', $question->topic);
        });

        $this->assertNull(QuestionBuilder::topic('   '));
        $this->assertNull(QuestionBuilder::topic(null));
    }

    /** @return list<Question> three 1-point true/false questions */
    private function questions(string $topic): array
    {
        return $this->inTenant($this->a, fn () => array_map(
            fn (int $i) => app(QuestionBuilder::class)->create($this->bank, [
                'type' => 'true_false', 'body' => "{$topic} {$i}", 'points' => 1, 'correct' => 'true', 'topic' => $topic,
            ]),
            [1, 2, 3],
        ));
    }

    /**
     * @param  list<Question>  $questions
     * @param  array<string, mixed>  $attributes
     */
    private function assessment(array $questions, array $attributes): Assessment
    {
        return $this->inTenant($this->a, function () use ($questions, $attributes) {
            $assessment = Assessment::query()->create(['course_id' => $this->course->id, 'title' => 'Exam '.uniqid(), 'status' => 'published', ...$attributes]);
            foreach ($questions as $i => $question) {
                AssessmentQuestion::query()->create(['course_id' => $this->course->id, 'assessment_id' => $assessment->id, 'question_id' => $question->id, 'position' => $i]);
            }

            return $assessment;
        });
    }

    /** @param  list<int>  $scores  one score per question, in order */
    private function attempt(Assessment $assessment, User $student, array $scores): void
    {
        $this->inTenant($this->a, function () use ($assessment, $student, $scores) {
            $attempt = Attempt::query()->create([
                'assessment_id' => $assessment->id, 'student_membership_id' => $this->membershipOf($this->a, $student)->id,
                'number' => 1, 'status' => 'graded', 'started_at' => now()->subDay(), 'submitted_at' => now()->subDay(),
                'layout' => [], 'score' => array_sum($scores), 'max_score' => count($scores), 'passed' => null, 'graded_at' => now(),
            ]);
            foreach ($assessment->items()->orderBy('position')->get() as $i => $item) {
                AttemptAnswer::query()->create([
                    'attempt_id' => $attempt->id, 'question_id' => $item->question_id, 'points' => 1, 'auto_score' => $scores[$i],
                ]);
            }
        });
    }
}
