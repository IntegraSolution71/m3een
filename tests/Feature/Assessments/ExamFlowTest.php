<?php

namespace Tests\Feature\Assessments;

use App\Models\User;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\Question;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Building an exam, taking it, automatic and manual grading, attempt and
 * time limits, releasing results, quiz lessons, and who sees what.
 */
class ExamFlowTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    public function test_a_teacher_builds_and_publishes_an_exam_from_a_bank(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $teacher);
        $source = $this->exam($a, $course, ['status' => 'draft']);
        $questionIds = $this->inTenant($a, fn () => $source->items()->pluck('question_id')->all());

        $this->actingAs($teacher)->post($this->host($a, "/manage/courses/{$course->id}/assessments"), ['title' => 'اختبار الوحدة', 'type' => 'exam'])
            ->assertRedirect();
        $exam = $this->inTenant($a, fn () => Assessment::query()->where('title', 'اختبار الوحدة')->sole());
        $base = $this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}");

        // No publishing an empty exam.
        $this->put($base, $this->settings(['status' => 'published']))->assertSessionHasErrors('status');

        $this->put("{$base}/questions", ['items' => [
            ['question_id' => $questionIds[0], 'points' => 5],
            ['question_id' => $questionIds[2]],
        ]])->assertSessionHasNoErrors();
        $this->put($base, $this->settings(['status' => 'published', 'time_limit_minutes' => 30, 'pass_percent' => 60]))->assertSessionHasNoErrors();

        $this->get($base)->assertOk()->assertInertia(fn ($p) => $p
            ->component('manage/assessments/edit')
            ->has('items', 2)
            ->where('assessment.total_points', 6)
            ->where('assessment.status', 'published'));

        // Another course's question cannot be put in this exam.
        $other = $this->exam($a, $this->course($a, [], 1, $teacher));
        $foreign = $this->inTenant($a, fn () => $other->items()->value('question_id'));
        $this->put("{$base}/questions", ['items' => [['question_id' => $foreign]]])->assertSessionHasErrors('items.0.question_id');

        $this->get($this->host($a, "/manage/courses/{$course->id}/assessments"))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/assessments/index')->has('assessments', 2)->has('banks', 1));
    }

    public function test_a_student_takes_an_exam_and_is_graded_automatically(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course, ['pass_percent' => 50, 'shuffle_questions' => true, 'shuffle_options' => true]);

        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/exams"))
            ->assertOk()->assertInertia(fn ($p) => $p->component('exams/index')->has('assessments', 1));
        $this->get($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}"))
            ->assertOk()->assertInertia(fn ($p) => $p->component('exams/show')->where('cannotStart', null)->where('assessment.total_points', 5));

        $this->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"))->assertRedirect();
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $this->assertSame(1, $attempt->number);
        $this->assertSame(5.0, $attempt->max_score);
        $this->assertCount(4, $attempt->layout);

        // Starting again returns the same open attempt.
        $this->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"))->assertRedirect("/attempts/{$attempt->id}");
        $this->assertSame(1, $this->inTenant($a, fn () => Attempt::query()->count()));

        // The taking page never carries the answer key.
        $this->get($this->host($a, "/attempts/{$attempt->id}"))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('exams/take')->has('questions', 4)->missing('questions.0.options.0.is_correct')->missing('questions.0.explanation'));

        $answers = $this->rightAnswers($a, $exam);
        $single = $this->questionOfType($a, $exam, 'single');
        $answers[$single->id] = ['option_ids' => [$single->options->firstWhere('is_correct', false)->id]];

        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $answers])->assertSessionHasNoErrors();
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => [], 'submit' => true])->assertRedirect("/attempts/{$attempt->id}");

        $attempt = $this->reload($a, $attempt);
        $this->assertSame(Attempt::GRADED, $attempt->status);
        $this->assertSame(3.0, $attempt->score);
        $this->assertTrue($attempt->passed);

        $this->get($this->host($a, "/attempts/{$attempt->id}"))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('exams/result')->where('visible', true)->where('attempt.percent', 60)->has('questions', 4)
                // show_answers is off: no answer key in the result either.
                ->missing('questions.0.options.0.is_correct'));

        // Handed in: no more saving.
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $answers])->assertSessionHasErrors('attempt');
    }

    public function test_saving_refuses_options_and_questions_from_outside_the_attempt(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course);
        $other = $this->exam($a, $course);
        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $single = $this->questionOfType($a, $exam, 'single');
        $foreignSingle = $this->questionOfType($a, $other, 'single');

        $url = $this->host($a, "/attempts/{$attempt->id}");
        $this->put($url, ['answers' => [$single->id => ['option_ids' => [$foreignSingle->options[0]->id]]]])->assertSessionHasErrors('answers');
        $this->put($url, ['answers' => [$single->id => ['option_ids' => $single->options->pluck('id')->take(2)->all()]]])->assertSessionHasErrors('answers');
        $this->put($url, ['answers' => [$foreignSingle->id => ['option_ids' => []]]])->assertSessionHasErrors('answers');

        // Another student cannot see or touch the attempt.
        $intruder = $this->member($a, 'student');
        $this->enroll($a, $course, $intruder);
        $this->actingAs($intruder)->get($url)->assertNotFound();
        $this->put($url, ['answers' => []])->assertNotFound();
        $this->post("{$url}/submit")->assertNotFound();
    }

    public function test_attempt_limits_windows_and_enrollment_decide_who_may_start(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course, ['attempts_allowed' => 1]);
        $start = $this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start");

        $this->actingAs($student)->post($start)->assertRedirect();
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $this->post($this->host($a, "/attempts/{$attempt->id}/submit"))->assertRedirect();
        $this->post($start)->assertForbidden();
        $this->get($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}"))
            ->assertInertia(fn ($p) => $p->where('cannotStart', 'no_attempts_left'));

        $later = $this->exam($a, $course, ['opens_at' => now()->addDay()]);
        $this->post($this->host($a, "/learn/{$course->slug}/exams/{$later->id}/start"))->assertForbidden();

        $closed = $this->exam($a, $course, ['closes_at' => now()->subMinute(), 'opens_at' => now()->subDay()]);
        $this->post($this->host($a, "/learn/{$course->slug}/exams/{$closed->id}/start"))->assertForbidden();

        // A draft exam does not exist for students.
        $draft = $this->exam($a, $course, ['status' => 'draft']);
        $this->get($this->host($a, "/learn/{$course->slug}/exams/{$draft->id}"))->assertNotFound();

        // Not enrolled: not found.
        $stranger = $this->member($a, 'student');
        $this->actingAs($stranger)->get($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}"))->assertNotFound();
        $this->post($start)->assertNotFound();
    }

    public function test_the_clock_hands_in_an_attempt_with_what_was_saved(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course, ['time_limit_minutes' => 10]);

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $this->assertEqualsWithDelta(600, $attempt->started_at->diffInSeconds($attempt->deadline_at), 2);

        $single = $this->questionOfType($a, $exam, 'single');
        $right = [$single->id => ['option_ids' => [$single->options->firstWhere('is_correct', true)->id]]];
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $right])->assertSessionHasNoErrors();

        // Inside the grace period a last save still counts.
        $this->travel(10 * 60 + 10)->seconds();
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $right])->assertSessionHasNoErrors();

        $this->travel(60)->seconds();
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $right])->assertSessionHasErrors('attempt');

        $attempt = $this->reload($a, $attempt);
        $this->assertSame(Attempt::GRADED, $attempt->status);
        $this->assertTrue($attempt->auto_submitted);
        $this->assertSame(2.0, $attempt->score);
        $this->assertTrue($attempt->submitted_at->equalTo($attempt->deadline_at));
    }

    public function test_the_closing_time_shortens_the_deadline(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course, ['time_limit_minutes' => 60, 'closes_at' => now()->addMinutes(15)]);

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $this->assertEqualsWithDelta(15 * 60, $attempt->started_at->diffInSeconds($attempt->deadline_at), 2);
    }

    public function test_essays_and_files_are_graded_by_hand_and_released_to_student_and_parent(): void
    {
        Storage::fake('local');
        config(['m3een.files_disk' => 'local']);
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course, ['results_release' => 'manual', 'show_answers' => true, 'pass_percent' => 50], ['essay', 'file']);
        $parent = $this->member($a, 'parent');
        $this->inTenant($a, fn () => GuardianLink::query()->create([
            'parent_membership_id' => $this->membershipOf($a, $parent)->id,
            'student_membership_id' => $this->membershipOf($a, $student)->id,
            'verified_at' => now(),
        ]));

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $file = $this->questionOfType($a, $exam, 'file');
        $this->post($this->host($a, "/attempts/{$attempt->id}/files/{$file->id}"), [
            'file' => UploadedFile::fake()->create('homework.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $this->rightAnswers($a, $exam), 'submit' => true])->assertRedirect();

        $attempt = $this->reload($a, $attempt);
        $this->assertSame(Attempt::SUBMITTED, $attempt->status);
        $this->assertNull($attempt->score);

        // Waiting for a grader: the student sees no score yet, the parent nothing.
        $this->get($this->host($a, "/attempts/{$attempt->id}"))->assertInertia(fn ($p) => $p->component('exams/result')->where('visible', false)->where('attempt.score', null)->has('questions', 0));
        $this->actingAs($parent)->get($this->host($a, "/attempts/{$attempt->id}"))->assertNotFound();

        // The owner grades: both manual answers, and overrides nothing else.
        $owner = $this->ownerOf($a);
        $answers = $this->inTenant($a, fn () => AttemptAnswer::query()->with('question')->get()->keyBy(fn ($x) => $x->question->type));
        $grade = $this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}/attempts/{$attempt->id}");

        $this->actingAs($owner)->get($grade)->assertOk()->assertInertia(fn ($p) => $p->component('manage/assessments/grade')->has('questions', 6)->where('questions.0.options.0.is_correct', fn ($v) => is_bool($v)));
        $this->get($this->host($a, "/attempt-files/{$answers['file']->id}"))->assertOk()->assertDownload('homework.pdf');

        $this->put($grade, ['marks' => [$answers['essay']->id => ['score' => 4]]])->assertSessionHasErrors();
        $this->put($grade, ['marks' => [$answers['essay']->id => ['score' => 2.5, 'feedback' => 'أحسنت']]])->assertSessionHasNoErrors();
        $this->assertSame(Attempt::SUBMITTED, $this->reload($a, $attempt)->status);
        $this->put($grade, ['marks' => [$answers['file']->id => ['score' => 3]]])->assertSessionHasNoErrors();

        $attempt = $this->reload($a, $attempt);
        $this->assertSame(Attempt::GRADED, $attempt->status);
        $this->assertSame(10.5, $attempt->score);
        $this->assertSame(11.0, $attempt->max_score);

        // Graded but not released.
        $this->actingAs($student)->get($this->host($a, "/attempts/{$attempt->id}"))->assertInertia(fn ($p) => $p->where('visible', false));
        $this->actingAs($parent)->get($this->host($a, "/children/{$this->membershipOf($a, $student)->id}"))->assertInertia(fn ($p) => $p->has('results', 0));

        $this->actingAs($owner)->post($this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}/release"))->assertRedirect();

        $this->actingAs($student)->get($this->host($a, "/attempts/{$attempt->id}"))
            ->assertInertia(fn ($p) => $p->where('visible', true)->where('attempt.percent', 95)->where('questions.4.feedback', 'أحسنت')
                ->where('questions.0.options.0.is_correct', fn ($v) => is_bool($v)));
        $this->actingAs($parent)->get($this->host($a, "/attempts/{$attempt->id}"))->assertOk()->assertInertia(fn ($p) => $p->where('visible', true)->where('own', false));
        $this->get($this->host($a, "/attempt-files/{$answers['file']->id}"))->assertOk();
        $this->get($this->host($a, "/children/{$this->membershipOf($a, $student)->id}"))->assertInertia(fn ($p) => $p->has('results', 1)->where('results.0.percent', 95));

        // A parent of someone else sees nothing.
        $otherParent = $this->member($a, 'parent');
        $this->actingAs($otherParent)->get($this->host($a, "/attempts/{$attempt->id}"))->assertNotFound();
        $this->get($this->host($a, "/attempt-files/{$answers['file']->id}"))->assertNotFound();

        // Grading is in the audit log.
        $this->assertTrue($this->inTenant($a, fn () => \DB::table('audit_logs')->where('action', 'attempts.graded')->exists()));
    }

    public function test_only_graders_grade_and_only_after_hand_in(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course, [], ['essay']);
        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $essay = $this->inTenant($a, fn () => AttemptAnswer::query()->whereHas('question', fn ($q) => $q->where('type', 'essay'))->sole());
        $grade = $this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}/attempts/{$attempt->id}");

        $this->actingAs($this->ownerOf($a))->put($grade, ['marks' => [$essay->id => ['score' => 1]]])->assertSessionHasErrors('marks');

        $this->actingAs($student)->post($this->host($a, "/attempts/{$attempt->id}/submit"));
        $this->put($grade, ['marks' => [$essay->id => ['score' => 1]]])->assertForbidden();
        $this->get($this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}/attempts"))->assertForbidden();

        $outsider = $this->member($a, 'teacher');
        $this->actingAs($outsider)->put($grade, ['marks' => [$essay->id => ['score' => 1]]])->assertForbidden();

        // A blank essay needs no grader: it scores zero at once.
        $this->assertSame(Attempt::GRADED, $this->reload($a, $attempt)->status);
    }

    public function test_passing_the_exam_of_a_quiz_lesson_completes_the_lesson(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $quiz = $this->inTenant($a, function () use ($course) {
            $section = $course->sections()->first();

            return Lesson::query()->create(['course_id' => $course->id, 'section_id' => $section->id, 'title' => 'Quiz', 'type' => 'quiz', 'position' => 9, 'status' => 'published']);
        });
        $exam = $this->exam($a, $course, ['lesson_id' => $quiz->id, 'pass_percent' => 80, 'attempts_allowed' => null]);

        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/lessons/{$quiz->id}"))
            ->assertInertia(fn ($p) => $p->where('assessment.id', $exam->id));
        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$quiz->id}/complete"))->assertStatus(422);

        // Fails first (score 0 of 5), then passes.
        $this->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $first = $this->inTenant($a, fn () => Attempt::query()->sole());
        $this->post($this->host($a, "/attempts/{$first->id}/submit"));
        $this->assertFalse($this->reload($a, $first)->passed);
        $this->assertFalse($this->lessonDone($a, $quiz));

        $this->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $second = $this->inTenant($a, fn () => Attempt::query()->where('number', 2)->sole());
        $this->put($this->host($a, "/attempts/{$second->id}"), ['answers' => $this->rightAnswers($a, $exam), 'submit' => true]);
        $this->assertTrue($this->reload($a, $second)->passed);
        $this->assertTrue($this->lessonDone($a, $quiz));
    }

    public function test_an_exam_with_attempts_keeps_its_questions(): void
    {
        [$a, $course, $student] = $this->setUpCourse();
        $exam = $this->exam($a, $course);
        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}/questions"), ['items' => []])
            ->assertStatus(422);

        // Deleting it keeps the attempts.
        $this->delete($this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}"))->assertRedirect();
        $this->assertSame(1, $this->inTenant($a, fn () => Attempt::query()->count()));
        $this->assertSame(4, $this->inTenant($a, fn () => Question::query()->count()));
    }

    /** @return array{0: Tenant, 1: Course, 2: User} */
    private function setUpCourse(): array
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, [], 1);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);

        return [$a, $course, $student];
    }

    private function reload(Tenant $a, Attempt $attempt): Attempt
    {
        return $this->inTenant($a, fn () => Attempt::query()->findOrFail($attempt->id));
    }

    private function lessonDone(Tenant $a, Lesson $lesson): bool
    {
        return $this->inTenant($a, fn () => LessonProgress::query()->where('lesson_id', $lesson->id)->where('status', 'completed')->exists());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settings(array $overrides = []): array
    {
        return [
            'title' => 'اختبار الوحدة',
            'type' => 'exam',
            'status' => 'draft',
            'attempts_allowed' => 1,
            'shuffle_questions' => false,
            'shuffle_options' => false,
            'results_release' => 'immediate',
            'show_answers' => false,
            ...$overrides,
        ];
    }
}
