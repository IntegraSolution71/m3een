<?php

namespace Tests\Feature\Assessments;

use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Assessments\Services\AnswerChecker;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Question banks: who may build them, every question type, the checks on
 * right answers, and what can change once a student has answered.
 */
class QuestionBankTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    public function test_a_teacher_builds_a_bank_with_every_question_type(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $teacher);

        $this->actingAs($teacher)->post($this->host($a, "/manage/courses/{$course->id}/banks"), ['title' => 'بنك الوحدة الأولى'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $bank = $this->inTenant($a, fn () => QuestionBank::query()->sole());

        $url = $this->host($a, "/manage/courses/{$course->id}/banks/{$bank->id}/questions");
        $this->post($url, ['type' => 'single', 'body' => 'ما ناتج ٢ + ٢؟', 'points' => 2, 'options' => [
            ['text' => '٣'], ['text' => '٤', 'is_correct' => true],
        ]])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'multiple', 'body' => 'Primes', 'points' => 1, 'options' => [
            ['text' => '2', 'is_correct' => true], ['text' => '3', 'is_correct' => true], ['text' => '4'],
        ]])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'true_false', 'body' => 'الأرض كروية', 'points' => 1, 'correct' => 'true'])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'short', 'body' => 'عاصمة مصر؟', 'points' => 1, 'accepted_answers' => ['القاهرة', '', 'Cairo']])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'essay', 'body' => 'اكتب فقرة', 'points' => 5])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'file', 'body' => 'ارفع الواجب', 'points' => 5])->assertSessionHasNoErrors();

        $questions = $this->inTenant($a, fn () => Question::query()->with('options')->orderBy('position')->get());
        $this->assertSame(['single', 'multiple', 'true_false', 'short', 'essay', 'file'], $questions->pluck('type')->all());
        $this->assertSame(['true', 'false'], $questions[2]->options->pluck('text')->all());
        $this->assertSame([true, false], $questions[2]->options->pluck('is_correct')->all());
        $this->assertSame(['القاهرة', 'Cairo'], $questions[3]->accepted_answers);
        $this->assertSame($course->id, $questions[0]->course_id);

        $this->get($this->host($a, "/manage/courses/{$course->id}/banks/{$bank->id}"))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/assessments/bank')->has('questions', 6)->where('questions.0.answered', false));
    }

    public function test_questions_need_valid_right_answers(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $course = $this->course($a, [], 1);
        $bank = $this->inTenant($a, fn () => QuestionBank::query()->create(['course_id' => $course->id, 'title' => 'B']));
        $url = $this->host($a, "/manage/courses/{$course->id}/banks/{$bank->id}/questions");

        $this->actingAs($owner);
        $this->post($url, ['type' => 'single', 'body' => 'x', 'points' => 1, 'options' => [['text' => 'a'], ['text' => 'b']]])->assertSessionHasErrors('options');
        $this->post($url, ['type' => 'single', 'body' => 'x', 'points' => 1, 'options' => [['text' => 'a', 'is_correct' => true], ['text' => 'b', 'is_correct' => true]]])->assertSessionHasErrors('options');
        $this->post($url, ['type' => 'single', 'body' => 'x', 'points' => 1, 'options' => [['text' => 'a', 'is_correct' => true]]])->assertSessionHasErrors('options');
        $this->post($url, ['type' => 'multiple', 'body' => 'x', 'points' => 1, 'options' => [['text' => 'a'], ['text' => 'b']]])->assertSessionHasErrors('options');
        $this->post($url, ['type' => 'true_false', 'body' => 'x', 'points' => 1])->assertSessionHasErrors('correct');
        $this->post($url, ['type' => 'short', 'body' => 'x', 'points' => 1, 'accepted_answers' => ['  ']])->assertSessionHasErrors('accepted_answers');
        $this->post($url, ['type' => 'essay', 'body' => 'x', 'points' => 0])->assertSessionHasErrors('points');
        $this->post($url, ['type' => 'riddle', 'body' => 'x', 'points' => 1])->assertSessionHasErrors('type');

        $this->assertSame(0, $this->inTenant($a, fn () => Question::query()->count()));
    }

    public function test_only_staff_who_may_build_exams_for_the_course_reach_its_banks(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, [], 1);
        $bank = $this->inTenant($a, fn () => QuestionBank::query()->create(['course_id' => $course->id, 'title' => 'B']));

        // A teacher who does not teach this course, and a student.
        foreach ([$this->member($a, 'teacher'), $this->member($a, 'student')] as $user) {
            $this->actingAs($user)->get($this->host($a, "/manage/courses/{$course->id}/assessments"))->assertForbidden();
            $this->get($this->host($a, "/manage/courses/{$course->id}/banks/{$bank->id}"))->assertForbidden();
            $this->post($this->host($a, "/manage/courses/{$course->id}/banks"), ['title' => 'x'])->assertForbidden();
            $this->post($this->host($a, "/manage/courses/{$course->id}/banks/{$bank->id}/questions"), ['type' => 'essay', 'body' => 'x', 'points' => 1])->assertForbidden();
        }

        // A bank of another course is not found under this one.
        $other = $this->course($a, [], 1);
        $this->actingAs($this->ownerOf($a))->get($this->host($a, "/manage/courses/{$other->id}/banks/{$bank->id}"))->assertNotFound();
    }

    public function test_an_answered_question_keeps_its_answer_key_and_is_hidden_rather_than_deleted(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $course = $this->course($a, [], 1);
        $exam = $this->exam($a, $course);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"))->assertRedirect();

        $single = $this->questionOfType($a, $exam, 'single');
        $this->actingAs($owner)->put($this->host($a, "/manage/courses/{$course->id}/questions/{$single->id}"), [
            'type' => 'essay', 'body' => 'New wording', 'points' => 9, 'options' => [],
        ])->assertSessionHasNoErrors();

        $fresh = $this->inTenant($a, fn () => Question::query()->with('options')->find($single->id));
        $this->assertSame('New wording', $fresh->body);
        $this->assertSame('single', $fresh->type);
        $this->assertSame(2.0, $fresh->points);
        $this->assertCount(3, $fresh->options);

        $this->delete($this->host($a, "/manage/courses/{$course->id}/questions/{$single->id}"))->assertRedirect();
        $this->assertNotNull($this->inTenant($a, fn () => Question::withTrashed()->find($single->id)?->deleted_at));

        // An unanswered question in a bank is removed for good.
        $bank = $fresh->bank_id;
        $this->post($this->host($a, "/manage/courses/{$course->id}/banks/{$bank}/questions"), ['type' => 'essay', 'body' => 'Temp', 'points' => 1]);
        $temp = $this->inTenant($a, fn () => Question::query()->where('body', 'Temp')->sole());
        $this->delete($this->host($a, "/manage/courses/{$course->id}/questions/{$temp->id}"))->assertRedirect();
        $this->assertNull($this->inTenant($a, fn () => Question::withTrashed()->find($temp->id)));
    }

    public function test_short_answers_ignore_case_spacing_and_arabic_letter_forms(): void
    {
        $same = [
            ['  Cairo ', 'cairo'],
            ['القاهرة', 'القاهره'],
            ['إسلام', 'اسلام'],
            ['مُعِين', 'معين'],
            ['على', 'علي'],
            ['١٢٣', '123'],
            ['القاهرة.', 'القاهرة'],
            ['الـقـاهـرة', 'القاهرة'],
        ];

        foreach ($same as [$x, $y]) {
            $this->assertSame(AnswerChecker::normalise($y), AnswerChecker::normalise($x), "{$x} should match {$y}");
        }

        $this->assertNotSame(AnswerChecker::normalise('الإسكندرية'), AnswerChecker::normalise('القاهرة'));
    }
}
