<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\Announcement;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Announcements (who may send to whom), in-app notifications, email
 * preferences, the unread count, and exam notifications.
 */
class NotificationTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_an_owner_announces_to_the_whole_academy_and_each_audience(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $teacher = $this->member($a, 'teacher');
        $student = $this->member($a, 'student');
        $parent = $this->member($a, 'parent');

        $this->actingAs($owner)->post($this->host($a, '/manage/announcements'), [
            'audience' => 'academy',
            'title' => 'إجازة عيد الأضحى',
            'body' => "الأكاديمية مغلقة من الأحد إلى الخميس.\nكل عام وأنتم بخير.",
            'send_email' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $announcement = $this->inTenant($a, fn () => Announcement::query()->sole());
        $this->assertSame(3, $announcement->recipients_count);
        foreach ([$teacher, $student, $parent] as $user) {
            $this->assertSame(['announcement'], $this->typesFor($a, $user));
        }
        // The sender does not notify themselves.
        $this->assertSame([], $this->typesFor($a, $owner));
        Mail::assertSent(NotificationMail::class, 3);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($student->email) && str_contains($m->text, 'مغلقة'));

        // Each audience reaches only its own people.
        $send = fn (string $audience) => $this->post($this->host($a, '/manage/announcements'), ['audience' => $audience, 'title' => $audience, 'body' => 'x']);
        $send('students');
        $send('parents');
        $send('staff');
        $this->assertSame(['announcement', 'announcement'], $this->typesFor($a, $student));
        $this->assertSame(['announcement', 'announcement'], $this->typesFor($a, $parent));
        $this->assertSame(['announcement', 'announcement'], $this->typesFor($a, $teacher));
        // No email unless asked for.
        Mail::assertSent(NotificationMail::class, 3);

        // Readers open it from their notifications.
        $note = $this->inTenant($a, fn () => Notification::query()->where('membership_id', $this->membershipOf($a, $student)->id)->whereRaw("data->>'announcement' = ?", [$announcement->id])->sole());
        $this->actingAs($student)->get($this->host($a, "/notifications/{$note->id}/open"))->assertRedirect("/announcements/{$announcement->id}");
        $this->get($this->host($a, "/announcements/{$announcement->id}"))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('announcements/show')->where('announcement.title', 'إجازة عيد الأضحى'));
        $this->assertNotNull($this->inTenant($a, fn () => $note->fresh()->read_at));

        // A member who joined later, and so never received it, cannot read it.
        $this->actingAs($this->member($a, 'student'))->get($this->host($a, "/announcements/{$announcement->id}"))->assertNotFound();
    }

    public function test_a_teacher_announces_only_to_their_own_course_or_class(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $teacher);
        $otherCourse = $this->course($a, [], 1, $this->member($a, 'teacher'));
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $classmate = $this->member($a, 'student');
        $outsider = $this->member($a, 'student');
        $parent = $this->member($a, 'parent');
        $this->inTenant($a, fn () => GuardianLink::query()->create([
            'parent_membership_id' => $this->membershipOf($a, $parent)->id,
            'student_membership_id' => $this->membershipOf($a, $student)->id,
            'verified_at' => now(),
        ]));
        $class = $this->inTenant($a, function () use ($a, $teacher, $classmate) {
            $class = ClassGroup::query()->create(['name' => 'A', 'teacher_membership_id' => $this->membershipOf($a, $teacher)->id]);
            $class->members()->create(['student_membership_id' => $this->membershipOf($a, $classmate)->id]);

            return $class;
        });

        $this->actingAs($teacher)->get($this->host($a, '/manage/announcements'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('audiences', ['course', 'class'])->has('courses', 1)->has('classes', 1));

        $this->post($this->host($a, '/manage/announcements'), ['audience' => 'academy', 'title' => 'x', 'body' => 'x'])->assertForbidden();
        $this->post($this->host($a, '/manage/announcements'), ['audience' => 'course', 'course_id' => $otherCourse->id, 'title' => 'x', 'body' => 'x'])->assertForbidden();

        $this->post($this->host($a, '/manage/announcements'), [
            'audience' => 'course', 'course_id' => $course->id, 'include_parents' => true, 'title' => 'Homework', 'body' => 'Page 12',
        ])->assertSessionHasNoErrors();
        $this->post($this->host($a, '/manage/announcements'), [
            'audience' => 'class', 'class_group_id' => $class->id, 'title' => 'Room change', 'body' => 'Room 4',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['announcement'], $this->typesFor($a, $student));
        $this->assertSame(['announcement'], $this->typesFor($a, $parent));
        $this->assertSame(['announcement'], $this->typesFor($a, $classmate));
        $this->assertSame([], $this->typesFor($a, $outsider));

        // Students cannot announce.
        $this->actingAs($student)->post($this->host($a, '/manage/announcements'), ['audience' => 'course', 'course_id' => $course->id, 'title' => 'x', 'body' => 'x'])->assertForbidden();
    }

    public function test_members_read_their_notifications_and_choose_what_is_emailed(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $student = $this->member($a, 'student');
        $other = $this->member($a, 'student');

        // The student turns off announcement emails.
        $this->actingAs($student)->put($this->host($a, '/notifications/preferences'), [
            'email_enabled' => true,
            'email_muted_types' => ['announcement'],
        ])->assertSessionHasNoErrors();
        $this->put($this->host($a, '/notifications/preferences'), ['email_enabled' => true, 'email_muted_types' => ['nonsense']])->assertSessionHasErrors();

        $this->actingAs($owner)->post($this->host($a, '/manage/announcements'), ['audience' => 'students', 'title' => 'One', 'body' => 'x', 'send_email' => true]);
        $this->post($this->host($a, '/manage/announcements'), ['audience' => 'students', 'title' => 'Two', 'body' => 'x', 'send_email' => true]);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($other->email));
        Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($student->email));

        $this->actingAs($student)->get($this->host($a, '/notifications'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('notifications/index')
                ->has('notifications', 2)
                ->where('unreadNotifications', 2)
                ->where('preferences.email_muted_types', ['announcement'])
                ->where('notifications.0.data.title', fn ($t) => in_array($t, ['One', 'Two'], true)));

        // Someone else's notification cannot be opened.
        $othersNote = $this->inTenant($a, fn () => Notification::query()->where('membership_id', $this->membershipOf($a, $other)->id)->firstOrFail());
        $this->get($this->host($a, "/notifications/{$othersNote->id}/open"))->assertNotFound();
        $this->assertNull($this->inTenant($a, fn () => $othersNote->fresh()->read_at));

        $this->post($this->host($a, '/notifications/read-all'))->assertRedirect();
        $this->get($this->host($a, '/notifications'))->assertInertia(fn (AssertableInertia $p) => $p->where('unreadNotifications', 0));
        // Only one's own are marked read.
        $this->assertSame(2, $this->inTenant($a, fn () => Notification::query()->where('membership_id', $this->membershipOf($a, $other)->id)->whereNull('read_at')->count()));

        // Turning email off altogether.
        $this->put($this->host($a, '/notifications/preferences'), ['email_enabled' => false])->assertSessionHasNoErrors();
        $this->assertFalse($this->inTenant($a, fn () => NotificationPreference::query()->sole()->wantsEmail('live_reminder')));
    }

    public function test_students_hear_when_an_exam_is_marked_or_results_are_released(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, [], 1);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $owner = $this->ownerOf($a);

        // Results shown at once: told when the hand marking is finished.
        $exam = $this->exam($a, $course, [], ['essay']);
        $attempt = $this->handIn($a, $course, $exam, $student);
        $essay = $this->inTenant($a, fn () => AttemptAnswer::query()->where('attempt_id', $attempt->id)->whereHas('question', fn ($q) => $q->where('type', 'essay'))->sole());
        $grade = $this->host($a, "/manage/courses/{$course->id}/assessments/{$exam->id}/attempts/{$attempt->id}");
        $this->actingAs($owner)->put($grade, ['marks' => [$essay->id => ['score' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(['attempt_graded'], $this->typesFor($a, $student));
        $note = $this->inTenant($a, fn () => Notification::query()->sole());
        $this->assertSame("/attempts/{$attempt->id}", $note->url);
        // Re-marking later does not notify again.
        $this->put($grade, ['marks' => [$essay->id => ['score' => 0]]])->assertSessionHasNoErrors();
        $this->assertSame(['attempt_graded'], $this->typesFor($a, $student));

        // Results held back: nothing until they are released, then one notice.
        $held = $this->exam($a, $course, ['results_release' => 'manual']);
        $this->handIn($a, $course, $held, $student);
        $this->assertSame(['attempt_graded'], $this->typesFor($a, $student));
        $this->actingAs($owner)->post($this->host($a, "/manage/courses/{$course->id}/assessments/{$held->id}/release"))->assertRedirect();
        $this->post($this->host($a, "/manage/courses/{$course->id}/assessments/{$held->id}/release"));
        $this->assertSame(['attempt_graded', 'results_released'], $this->typesFor($a, $student));
        $released = $this->inTenant($a, fn () => Notification::query()->where('type', 'results_released')->sole());
        $this->assertSame("/learn/{$course->slug}/exams/{$held->id}", $released->url);
    }

    private function handIn(Tenant $a, $course, $exam, User $student): Attempt
    {
        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"));
        $attempt = $this->inTenant($a, fn () => Attempt::query()->where('assessment_id', $exam->id)->sole());
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $this->rightAnswers($a, $exam), 'submit' => true])->assertRedirect();

        return $attempt;
    }

    /** @return list<string> sorted */
    private function typesFor(Tenant $tenant, User $user): array
    {
        return $this->inTenant($tenant, fn () => Notification::query()
            ->where('membership_id', $this->membershipOf($tenant, $user)->id)
            ->orderBy('type')
            ->pluck('type')->all());
    }
}
