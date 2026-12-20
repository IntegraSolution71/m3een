<?php

namespace Tests\Feature\Learning;

use App\Modules\Learning\Models\LessonAnswer;
use App\Modules\Learning\Models\LessonQuestion;
use App\Modules\Notifications\Models\Notification;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Lesson Q&A: students who can open a lesson ask under it; course staff
 * answer and the student is told; others cannot read or post; staff hide
 * questions; another academy's staff cannot touch them.
 */
class LessonQuestionTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_a_student_asks_staff_answer_and_each_side_is_notified(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        [$lesson] = $this->lessonsOf($a, $course);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $owner = $this->ownerOf($a);
        $ownerMembership = $this->membershipOf($a, $owner);
        $studentMembership = $this->membershipOf($a, $student);

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/questions"), ['body' => 'ما الفرق بين المثالين؟'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $question = $this->inTenant($a, fn () => LessonQuestion::query()->sole());
        $this->assertNull($question->answered_at);
        $this->inTenant($a, fn () => $this->assertSame(
            [$ownerMembership->id],
            Notification::query()->where('type', 'lesson_question')->pluck('membership_id')->all(),
        ));

        $this->actingAs($owner)->get($this->host($a, '/manage/student-questions'))
            ->assertOk()->assertInertia(fn ($p) => $p->component('manage/questions/index')->has('questions', 1)->where('questions.0.answered', false));

        $this->post($this->host($a, "/lesson-questions/{$question->id}/answers"), ['body' => 'الأول يستخدم الجمع.'])
            ->assertSessionHasNoErrors();
        $this->inTenant($a, function () use ($question, $studentMembership) {
            $this->assertNotNull($question->fresh()->answered_at);
            $this->assertTrue(LessonAnswer::query()->sole()->by_staff);
            $this->assertSame([$studentMembership->id], Notification::query()->where('type', 'lesson_answer')->pluck('membership_id')->all());
        });

        $this->get($this->host($a, '/manage/student-questions'))->assertInertia(fn ($p) => $p->has('questions', 0));
        $this->get($this->host($a, '/manage/student-questions?status=answered'))->assertInertia(fn ($p) => $p->has('questions', 1));

        // The student sees the answer under the lesson and can reply.
        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))
            ->assertInertia(fn ($p) => $p->has('questions', 1)->where('questions.0.mine', true)->has('questions.0.answers', 1)->where('questions.0.answers.0.by_staff', true));
        $this->post($this->host($a, "/lesson-questions/{$question->id}/answers"), ['body' => 'شكرا'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant($a, fn () => LessonAnswer::query()->count()));

        // Answered questions stay for other students.
        $this->delete($this->host($a, "/lesson-questions/{$question->id}"))->assertStatus(422);
    }

    public function test_people_who_cannot_open_the_lesson_cannot_ask_or_reply(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        [$lesson] = $this->lessonsOf($a, $course);
        $asker = $this->member($a, 'student');
        $this->enroll($a, $course, $asker);
        $this->actingAs($asker)->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/questions"), ['body' => 'Question one']);
        $question = $this->inTenant($a, fn () => LessonQuestion::query()->sole());

        $outsider = $this->member($a, 'student');
        $this->actingAs($outsider)->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/questions"), ['body' => 'Sneaky'])->assertNotFound();
        $this->post($this->host($a, "/lesson-questions/{$question->id}/answers"), ['body' => 'Sneaky'])->assertNotFound();

        // Another enrolled student may read but not reply to someone else's question.
        $classmate = $this->member($a, 'student');
        $this->enroll($a, $course, $classmate);
        $this->actingAs($classmate)->post($this->host($a, "/lesson-questions/{$question->id}/answers"), ['body' => 'Me too'])->assertForbidden();
        $this->delete($this->host($a, "/lesson-questions/{$question->id}"))->assertForbidden();
        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertInertia(fn ($p) => $p->has('questions', 1)->where('questions.0.mine', false));

        $this->actingAs($outsider)->get($this->host($a, '/manage/student-questions'))->assertForbidden();
        $this->assertSame(1, $this->inTenant($a, fn () => LessonQuestion::query()->count()));
    }

    public function test_sequential_courses_keep_questions_on_locked_lessons_closed(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['sequential' => true]);
        [, $second] = $this->lessonsOf($a, $course);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/lessons/{$second->id}/questions"), ['body' => 'Too early'])->assertNotFound();
        $this->assertSame(0, $this->inTenant($a, fn () => LessonQuestion::query()->count()));
    }

    public function test_the_asker_deletes_an_unanswered_question_and_staff_hide_one(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        [$lesson] = $this->lessonsOf($a, $course);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $classmate = $this->member($a, 'student');
        $this->enroll($a, $course, $classmate);

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/questions"), ['body' => 'Delete me']);
        $first = $this->inTenant($a, fn () => LessonQuestion::query()->sole());
        $this->delete($this->host($a, "/lesson-questions/{$first->id}"))->assertRedirect();
        $this->assertSame(0, $this->inTenant($a, fn () => LessonQuestion::query()->count()));

        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/questions"), ['body' => 'Rude words']);
        $rude = $this->inTenant($a, fn () => LessonQuestion::query()->sole());

        $this->actingAs($this->ownerOf($a))->put($this->host($a, "/manage/student-questions/{$rude->id}/visibility"), ['hidden' => true])->assertRedirect();
        $this->assertNotNull($this->inTenant($a, fn () => $rude->fresh()->hidden_at));

        // Hidden from classmates, still visible to the person who asked.
        $this->actingAs($classmate)->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertInertia(fn ($p) => $p->has('questions', 0));
        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertInertia(fn ($p) => $p->has('questions', 1)->where('questions.0.hidden', true));
        $this->post($this->host($a, "/lesson-questions/{$rude->id}/answers"), ['body' => 'Why?'])->assertNotFound();
    }

    public function test_another_academys_staff_cannot_see_or_hide_questions(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('beta');
        $course = $this->course($a);
        [$lesson] = $this->lessonsOf($a, $course);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/questions"), ['body' => 'Private question']);
        $question = $this->inTenant($a, fn () => LessonQuestion::query()->sole());

        $other = $this->ownerOf($b);
        $this->actingAs($other)->get($this->host($b, '/manage/student-questions'))->assertOk()->assertInertia(fn ($p) => $p->has('questions', 0));
        $this->put($this->host($b, "/manage/student-questions/{$question->id}/visibility"), ['hidden' => true])->assertNotFound();
        $this->post($this->host($b, "/lesson-questions/{$question->id}/answers"), ['body' => 'Hi'])->assertNotFound();
        $this->assertNull($this->inTenant($a, fn () => $question->fresh()->hidden_at));
    }
}
