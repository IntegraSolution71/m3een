<?php

namespace Tests\Feature\People;

use App\Models\User;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\People\Models\StudentProfile;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The student directory, student profiles, and parents following their
 * children.
 */
class StudentsAndParentsTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_the_owner_lists_students_and_saves_a_profile(): void
    {
        $a = $this->academy('alpha');
        $student = $this->member($a, 'student', User::factory()->create(['name' => 'Laila Hassan']));
        $this->member($a, 'teacher');
        $membership = $this->membershipOf($a, $student);

        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, '/manage/students'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('manage/students/index')
                ->has('students', 1)
                ->where('students.0.name', 'Laila Hassan'));

        $this->put($this->host($a, "/manage/students/{$membership->id}/profile"), [
            'phone' => '+20 100 000 0000',
            'birth_date' => '2010-05-01',
            'grade' => 'الصف الثاني الإعدادي',
            'school' => 'مدرسة النور',
            'notes' => 'Needs extra practice',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $profile = $this->inTenant($a, fn () => StudentProfile::query()->sole());
        $this->assertSame('الصف الثاني الإعدادي', $profile->grade);

        $this->get($this->host($a, "/manage/students/{$membership->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('manage/students/show')
                ->where('profile.notes', 'Needs extra practice')
                ->where('canManage', true));
    }

    public function test_a_teacher_sees_only_students_of_their_own_courses_and_never_staff_notes(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $mine = $this->course($a, [], 1, $teacher);
        $other = $this->course($a);
        $myStudent = $this->member($a, 'student');
        $otherStudent = $this->member($a, 'student');
        $this->enroll($a, $mine, $myStudent);
        $this->enroll($a, $other, $otherStudent);
        $this->inTenant($a, fn () => StudentProfile::query()->create(['membership_id' => $this->membershipOf($a, $myStudent)->id, 'notes' => 'SECRET-NOTE']));

        $this->actingAs($teacher)
            ->get($this->host($a, '/manage/students'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('students', 1)
                ->where('students.0.id', $this->membershipOf($a, $myStudent)->id));

        $this->get($this->host($a, '/manage/students/'.$this->membershipOf($a, $myStudent)->id))
            ->assertOk()
            ->assertDontSee('SECRET-NOTE')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('canManage', false));
        $this->get($this->host($a, '/manage/students/'.$this->membershipOf($a, $otherStudent)->id))->assertNotFound();
        $this->put($this->host($a, '/manage/students/'.$this->membershipOf($a, $myStudent)->id.'/profile'), ['grade' => 'x'])->assertForbidden();
    }

    public function test_a_student_cannot_open_the_directory(): void
    {
        $a = $this->academy('alpha');
        $student = $this->member($a, 'student');

        $this->actingAs($student)->get($this->host($a, '/manage/students'))->assertForbidden();
        $this->get($this->host($a, '/manage/students/'.$this->membershipOf($a, $student)->id))->assertNotFound();
    }

    public function test_staff_link_a_parent_who_then_follows_the_child(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['title' => 'Algebra']);
        $child = $this->member($a, 'student', User::factory()->create(['name' => 'Omar']));
        $this->enroll($a, $course, $child);
        $childMembership = $this->membershipOf($a, $child);
        $parent = User::factory()->create(['email' => 'mother@example.com']);

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, "/manage/students/{$childMembership->id}/parents"), ['email' => 'MOTHER@example.com', 'relationship' => 'mother'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(['parent'], $this->rolesIn($a, $parent));
        $link = $this->inTenant($a, fn () => GuardianLink::query()->sole());
        $this->assertNotNull($link->verified_at);
        $this->assertSame('mother', $link->relationship);

        $this->actingAs($parent)
            ->get($this->host($a, '/children'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('children/index')->where('linked.0.name', 'Omar')->where('linked.0.active_courses', 1));
        $this->get($this->host($a, "/children/{$childMembership->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('children/show')->where('enrollments.0.course', 'Algebra'));

        // Another student is not their child.
        $stranger = $this->membershipOf($a, $this->member($a, 'student'));
        $this->get($this->host($a, "/children/{$stranger->id}"))->assertNotFound();

        // Once unlinked, the child is gone.
        $this->actingAs($this->ownerOf($a))
            ->delete($this->host($a, "/manage/students/{$childMembership->id}/parents/{$link->id}"))
            ->assertRedirect();
        $this->actingAs($parent)->get($this->host($a, "/children/{$childMembership->id}"))->assertNotFound();
    }

    public function test_linking_needs_an_existing_account_and_not_the_student_themself(): void
    {
        $a = $this->academy('alpha');
        $child = $this->member($a, 'student');
        $id = $this->membershipOf($a, $child)->id;

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, "/manage/students/{$id}/parents"), ['email' => 'nobody@example.com'])
            ->assertSessionHasErrors('email');
        $this->post($this->host($a, "/manage/students/{$id}/parents"), ['email' => $child->email])
            ->assertSessionHasErrors('email');
        $this->assertSame(0, $this->inTenant($a, fn () => GuardianLink::query()->count()));
    }

    public function test_a_teacher_cannot_link_parents(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $teacher);
        $child = $this->member($a, 'student');
        $this->enroll($a, $course, $child);

        $this->actingAs($teacher)
            ->post($this->host($a, '/manage/students/'.$this->membershipOf($a, $child)->id.'/parents'), ['email' => User::factory()->create()->email])
            ->assertForbidden();
    }
}
