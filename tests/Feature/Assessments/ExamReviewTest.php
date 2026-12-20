<?php

namespace Tests\Feature\Assessments;

use App\Models\User;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * After an exam: an extra attempt for one student, regrading a faulty
 * question (new key or full marks for everyone), question analysis and the
 * CSV download, and who may do each.
 */
class ExamReviewTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Course $course;

    private Assessment $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
        $this->course = $this->course($this->a);
        $this->exam = $this->exam($this->a, $this->course, ['attempts_allowed' => 1]);
    }

    /** A student takes the exam with these answers (keyed by question id) and hands it in. */
    private function take(User $student, array $answers): Attempt
    {
        $this->actingAs($student)->post($this->host($this->a, "/learn/{$this->course->slug}/exams/{$this->exam->id}/start"))->assertRedirect();
        $attempt = $this->inTenant($this->a, fn () => Attempt::query()->where('student_membership_id', $this->membershipOf($this->a, $student)->id)->orderByDesc('number')->firstOrFail());
        $this->put($this->host($this->a, "/attempts/{$attempt->id}"), ['answers' => $answers, 'submit' => true])->assertRedirect();

        return $this->inTenant($this->a, fn () => $attempt->fresh());
    }

    private function student(): User
    {
        $student = $this->member($this->a, 'student');
        $this->enroll($this->a, $this->course, $student);

        return $student;
    }

    private function base(): string
    {
        return $this->host($this->a, "/manage/courses/{$this->course->id}/assessments/{$this->exam->id}");
    }

    public function test_staff_give_one_student_an_extra_attempt(): void
    {
        $student = $this->student();
        $first = $this->take($student, $this->rightAnswers($this->a, $this->exam));
        $start = $this->host($this->a, "/learn/{$this->course->slug}/exams/{$this->exam->id}/start");
        $this->actingAs($student)->post($start)->assertForbidden();

        // A classmate cannot hand out attempts.
        $this->actingAs($this->student())->post("{$this->base()}/attempts/{$first->id}/extra")->assertForbidden();

        $this->actingAs($this->ownerOf($this->a))->post("{$this->base()}/attempts/{$first->id}/extra", ['reason' => 'انقطاع الكهرباء'])
            ->assertRedirect()->assertSessionHas('status', 'extra-attempt');

        $this->actingAs($student)->get($this->host($this->a, "/learn/{$this->course->slug}/exams/{$this->exam->id}"))
            ->assertInertia(fn ($p) => $p->where('assessment.attempts_allowed', 2)->where('cannotStart', null));
        $this->post($start)->assertRedirect();
        $this->assertSame(2, $this->inTenant($this->a, fn () => Attempt::query()->max('number')));
        $this->post($this->host($this->a, '/attempts/'.$this->inTenant($this->a, fn () => Attempt::query()->where('number', 2)->value('id')).'/submit'));
        $this->post($start)->assertForbidden();
    }

    public function test_changing_the_key_remarks_every_handed_in_attempt(): void
    {
        $single = $this->questionOfType($this->a, $this->exam, 'single');
        $wrong = $single->options->firstWhere('is_correct', false);
        $right = $this->rightAnswers($this->a, $this->exam);

        $good = $this->take($this->student(), $right);
        $other = $this->take($this->student(), [...$right, $single->id => ['option_ids' => [$wrong->id]]]);
        $this->assertSame(5.0, $good->score);
        $this->assertSame(3.0, $other->score);

        // The key was wrong: the "wrong" option was the right one.
        $this->actingAs($this->ownerOf($this->a))->put("{$this->base()}/questions/{$single->id}/regrade", ['correct_option_ids' => [$wrong->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'regraded');

        $this->inTenant($this->a, function () use ($good, $other) {
            $this->assertSame(3.0, $good->fresh()->score);
            $this->assertSame(5.0, $other->fresh()->score);
        });

        // A single-choice question has exactly one right option.
        $this->put("{$this->base()}/questions/{$single->id}/regrade", ['correct_option_ids' => $single->options->pluck('id')->take(2)->all()])
            ->assertSessionHasErrors('correct_option_ids');
    }

    public function test_full_marks_for_everyone_and_new_accepted_answers(): void
    {
        $tf = $this->questionOfType($this->a, $this->exam, 'true_false');
        $short = $this->questionOfType($this->a, $this->exam, 'short');
        $answers = [...$this->rightAnswers($this->a, $this->exam), $short->id => ['text' => 'مصر القاهرة'], $tf->id => ['option_ids' => [$tf->options->firstWhere('is_correct', false)->id]]];
        $attempt = $this->take($this->student(), $answers);
        $this->assertSame(3.0, $attempt->score);

        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->put("{$this->base()}/questions/{$tf->id}/regrade", ['award_full_marks' => true])->assertSessionHasNoErrors();
        $this->assertSame(4.0, $this->inTenant($this->a, fn () => $attempt->fresh()->score));

        $this->put("{$this->base()}/questions/{$short->id}/regrade", ['accepted_answers' => ['القاهرة', 'مصر القاهرة']])->assertSessionHasNoErrors();
        $this->assertSame(5.0, $this->inTenant($this->a, fn () => $attempt->fresh()->score));

        // Later attempts get the full marks too.
        $later = $this->take($this->student(), [...$answers, $tf->id => ['option_ids' => []]]);
        $this->assertSame(5.0, $later->score);

        $this->actingAs($owner)->put("{$this->base()}/questions/{$tf->id}/regrade", ['award_full_marks' => false])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(4.0, $this->inTenant($this->a, fn () => $attempt->fresh()->score));
    }

    public function test_analysis_and_csv_show_how_each_question_went(): void
    {
        $single = $this->questionOfType($this->a, $this->exam, 'single');
        $wrong = $single->options->firstWhere('is_correct', false);
        $right = $this->rightAnswers($this->a, $this->exam);
        $this->take($this->student(), $right);
        $this->take($this->student(), [...$right, $single->id => ['option_ids' => [$wrong->id]]]);

        $this->actingAs($this->ownerOf($this->a))->get("{$this->base()}/analysis")->assertOk()->assertInertia(fn ($p) => $p
            ->component('manage/assessments/analysis')
            ->where('handedIn', 2)
            ->has('items', 4)
            ->where('items.0.facility', 50)
            ->where('items.0.discrimination', null)
            ->where('items.1.facility', 100));

        $csv = $this->get("{$this->base()}/attempts.csv")->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(3, $lines);
        $this->assertStringContainsString('student,email,attempt,status', $lines[0]);

        $this->actingAs($this->student())->get("{$this->base()}/analysis")->assertForbidden();
        $this->get("{$this->base()}/attempts.csv")->assertForbidden();
    }

    public function test_another_academy_cannot_reach_the_tools(): void
    {
        $b = $this->academy('beta');
        $attempt = $this->take($this->student(), $this->rightAnswers($this->a, $this->exam));
        $single = $this->questionOfType($this->a, $this->exam, 'single');
        $base = $this->host($b, "/manage/courses/{$this->course->id}/assessments/{$this->exam->id}");

        $this->actingAs($this->ownerOf($b));
        $this->get("{$base}/analysis")->assertNotFound();
        $this->get("{$base}/attempts.csv")->assertNotFound();
        $this->put("{$base}/questions/{$single->id}/regrade", ['award_full_marks' => true])->assertNotFound();
        $this->post("{$base}/attempts/{$attempt->id}/extra")->assertNotFound();
    }
}
