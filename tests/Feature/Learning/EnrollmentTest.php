<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Learning\Models\Enrollment;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Enrollment before payments exist: free courses by the student, any
 * course by staff with students.manage.
 */
class EnrollmentTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_a_signed_in_visitor_enrolls_in_a_free_course_and_joins_the_academy_as_a_student(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $visitor = User::factory()->create();
        $first = $this->lessonsOf($a, $course)[0];

        $this->actingAs($visitor)
            ->post($this->host($a, "/courses/{$course->slug}/enroll"))
            ->assertRedirect($this->host($a, "/learn/{$course->slug}/lessons/{$first->id}"));

        $this->assertSame(['student'], $this->rolesIn($a, $visitor));
        $enrollment = $this->inTenant($a, fn () => Enrollment::query()->sole());
        $this->assertSame('free', $enrollment->source);
        $this->assertTrue($enrollment->grantsAccess());

        $this->get($this->host($a, '/learn'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('learn/index')->where('enrollments.0.course.slug', $course->slug));
    }

    public function test_enrolling_twice_keeps_one_enrollment(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $student = $this->member($a, 'student');

        $this->actingAs($student)->post($this->host($a, "/courses/{$course->slug}/enroll"))->assertRedirect();
        $this->post($this->host($a, "/courses/{$course->slug}/enroll"))->assertRedirect();

        $this->assertSame(1, $this->inTenant($a, fn () => Enrollment::query()->count()));
    }

    public function test_a_priced_course_cannot_be_self_enrolled_until_payments_exist(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['price_minor' => 50000]);

        $this->actingAs($this->member($a, 'student'))
            ->post($this->host($a, "/courses/{$course->slug}/enroll"))
            ->assertSessionHasErrors('course');

        $this->assertSame(0, $this->inTenant($a, fn () => Enrollment::query()->count()));
    }

    public function test_drafts_and_private_courses_are_not_open_for_self_enrollment(): void
    {
        $a = $this->academy('alpha');
        $draft = $this->course($a, ['status' => 'draft']);
        $private = $this->course($a, ['visibility' => 'private']);
        $this->actingAs($this->member($a, 'student'));

        $this->post($this->host($a, "/courses/{$draft->slug}/enroll"))->assertNotFound();
        $this->post($this->host($a, "/courses/{$private->slug}/enroll"))->assertNotFound();
        $this->get($this->host($a, "/courses/{$draft->slug}"))->assertNotFound();
    }

    public function test_prerequisites_must_be_completed_first(): void
    {
        $a = $this->academy('alpha');
        $intro = $this->course($a, ['title' => 'مقدمة'], lessons: 1);
        $advanced = $this->course($a);
        $this->inTenant($a, fn () => $advanced->prerequisites()->attach($intro->id, ['id' => (string) Str::uuid(), 'tenant_id' => $a->id]));
        $student = $this->member($a, 'student');

        $this->actingAs($student)
            ->post($this->host($a, "/courses/{$advanced->slug}/enroll"))
            ->assertSessionHasErrors(['course' => 'أكمل هذه الدورات أولًا: مقدمة']);

        $this->post($this->host($a, "/courses/{$intro->slug}/enroll"))->assertRedirect();
        $lesson = $this->lessonsOf($a, $intro)[0];
        $this->post($this->host($a, "/learn/{$intro->slug}/lessons/{$lesson->id}/complete"))->assertRedirect();

        $this->post($this->host($a, "/courses/{$advanced->slug}/enroll"))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant($a, fn () => Enrollment::query()->count()));
    }

    public function test_staff_enroll_a_student_in_a_priced_course_and_can_end_and_restore_access(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['price_minor' => 50000]);
        $student = User::factory()->create(['email' => 'student@example.test']);
        $this->actingAs($this->ownerOf($a));

        $this->post($this->host($a, "/manage/courses/{$course->id}/students"), [
            'email' => 'STUDENT@example.test',
            'expires_at' => now()->addMonth()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $enrollment = $this->inTenant($a, fn () => Enrollment::query()->sole());
        $this->assertSame('manual', $enrollment->source);
        $this->assertNotNull($enrollment->expires_at);
        $this->assertSame(['student'], $this->rolesIn($a, $student));

        $this->post($this->host($a, "/manage/courses/{$course->id}/students/{$enrollment->id}/revoke"))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('revoked', $this->inTenant($a, fn () => Enrollment::query()->sole()->status));

        // A revoked student cannot open lessons or enroll again on their own.
        $lesson = $this->lessonsOf($a, $course)[0];
        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertForbidden();

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, "/manage/courses/{$course->id}/students/{$enrollment->id}/reinstate"))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('active', $this->inTenant($a, fn () => Enrollment::query()->sole()->status));

        $this->get($this->host($a, "/manage/courses/{$course->id}/students"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('manage/courses/students')->where('enrollments.0.email', 'student@example.test'));
    }

    public function test_staff_cannot_enroll_an_email_without_an_account(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, "/manage/courses/{$course->id}/students"), ['email' => 'nobody@example.test'])
            ->assertSessionHasErrors('email');
    }

    public function test_a_teacher_sees_students_of_their_own_course_but_cannot_enroll(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, owner: $teacher);
        $this->enroll($a, $course, $this->member($a, 'student'));

        $this->actingAs($teacher)
            ->get($this->host($a, "/manage/courses/{$course->id}/students"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('canManage', false)->has('enrollments', 1));

        $this->post($this->host($a, "/manage/courses/{$course->id}/students"), ['email' => $teacher->email])->assertForbidden();
    }

    public function test_access_ends_when_the_enrollment_expires(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['access_days' => 30]);
        $student = $this->member($a, 'student');
        $enrollment = $this->enroll($a, $course, $student);
        $lesson = $this->lessonsOf($a, $course)[1];

        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $enrollment->expires_at->getTimestamp(), 5);
        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertOk();

        $this->travel(31)->days();
        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertForbidden();
    }
}
