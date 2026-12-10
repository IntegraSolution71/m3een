<?php

namespace Tests\Feature\Learning;

use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Which lessons open for whom (previews, enrollment, drip, sequence),
 * and progress up to course completion.
 */
class ProgressionTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_visitors_open_preview_lessons_only(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        [$l1, $l2] = $this->lessonsOf($a, $course);
        $this->inTenant($a, fn () => Lesson::query()->whereKey($l1->id)->update(['is_preview' => true]));

        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l1->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson')->where('lesson.body', 'Body of lesson 1')->where('enrollment', null));

        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l2->id}"))->assertForbidden();

        $this->get($this->host($a, "/courses/{$course->slug}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('site/course')
                ->where('outline.0.lessons.0.state', 'available')
                ->where('outline.0.lessons.1.state', 'locked')
                ->where('outline.0.lessons.1.reason', 'enroll'));
    }

    public function test_draft_lessons_are_hidden_from_students_and_shown_to_staff(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        [, , $l3] = $this->lessonsOf($a, $course);
        $this->inTenant($a, fn () => Lesson::query()->whereKey($l3->id)->update(['status' => 'draft']));
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);

        $this->actingAs($student)->get($this->host($a, "/courses/{$course->slug}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('outline.0.lessons', 2));
        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l3->id}"))->assertForbidden();

        $this->actingAs($this->ownerOf($a))->get($this->host($a, "/learn/{$course->slug}/lessons/{$l3->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('isStaff', true));
    }

    public function test_a_sequential_course_opens_lessons_in_order(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['sequential' => true]);
        [$l1, $l2, $l3] = $this->lessonsOf($a, $course);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student);

        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l2->id}"))->assertForbidden();

        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$l1->id}/complete"))->assertRedirect();
        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l2->id}"))->assertOk();
        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l3->id}"))->assertForbidden();

        $this->get($this->host($a, "/courses/{$course->slug}"))
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('outline.0.lessons.0.state', 'completed')
                ->where('outline.0.lessons.1.state', 'available')
                ->where('outline.0.lessons.2.reason', 'sequence'));
    }

    public function test_drip_lessons_open_days_after_enrollment(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        [, $l2] = $this->lessonsOf($a, $course);
        $this->inTenant($a, fn () => Lesson::query()->whereKey($l2->id)->update(['drip_after_days' => 7]));
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student);

        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l2->id}"))->assertForbidden();
        $this->get($this->host($a, "/courses/{$course->slug}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('outline.0.lessons.1.reason', 'drip')->whereNot('outline.0.lessons.1.available_at', null));

        $this->travel(8)->days();
        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$l2->id}"))->assertOk();
    }

    public function test_completing_every_lesson_completes_the_course(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, lessons: 3);
        $lessons = $this->lessonsOf($a, $course);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student);

        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lessons[0]->id}/complete"))->assertSessionHas('status', 'lesson-completed');
        $this->assertSame(33, $this->inTenant($a, fn () => Enrollment::query()->sole()->progress_percent));

        // Completing the same lesson again changes nothing.
        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lessons[0]->id}/complete"));
        $this->assertSame(1, $this->inTenant($a, fn () => LessonProgress::query()->count()));

        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lessons[1]->id}/complete"));
        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lessons[2]->id}/complete"))->assertSessionHas('status', 'course-completed');

        $enrollment = $this->inTenant($a, fn () => Enrollment::query()->sole());
        $this->assertSame(100, $enrollment->progress_percent);
        $this->assertSame('completed', $enrollment->status);
        $this->assertNotNull($enrollment->completed_at);
        $this->assertTrue($enrollment->grantsAccess(), 'A completed course stays open for review.');
    }

    public function test_watched_seconds_are_recorded_and_capped(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $lesson = $this->lessonsOf($a, $course)[0];
        $this->inTenant($a, fn () => Lesson::query()->whereKey($lesson->id)->update(['duration_seconds' => 600]));
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student);

        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/watched"), ['seconds' => 120])->assertNoContent();
        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/watched"), ['seconds' => 60])->assertNoContent();
        $this->assertSame(120, $this->inTenant($a, fn () => LessonProgress::query()->sole()->seconds_watched), 'Progress never goes backwards.');

        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/watched"), ['seconds' => 86400]);
        $this->assertSame(660, $this->inTenant($a, fn () => LessonProgress::query()->sole()->seconds_watched));
    }

    public function test_people_who_are_not_enrolled_cannot_record_progress(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $lesson = $this->lessonsOf($a, $course)[0];
        $this->inTenant($a, fn () => Lesson::query()->whereKey($lesson->id)->update(['is_preview' => true]));

        $this->actingAs($this->member($a, 'student'))
            ->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/complete"))
            ->assertForbidden();
    }
}
