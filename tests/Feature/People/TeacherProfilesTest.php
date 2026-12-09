<?php

namespace Tests\Feature\People;

use App\Models\User;
use App\Modules\People\Models\TeacherProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class TeacherProfilesTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_a_teacher_writes_their_profile_and_it_shows_on_the_site_only_when_public(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher', User::factory()->create(['name' => 'Mona Adel']));
        $course = $this->course($a, ['title' => 'Physics 1'], 1, $teacher);

        $this->actingAs($teacher)
            ->put($this->host($a, '/manage/teacher-profile'), ['headline' => 'Physics teacher', 'bio' => 'Ten years in class.'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->get($this->host($a, '/teachers'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('teachers', 0));

        $this->put($this->host($a, '/manage/teacher-profile'), ['headline' => 'Physics teacher', 'is_public' => '1'])->assertRedirect();

        $this->get($this->host($a, '/teachers'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('site/teachers')
                ->where('teachers.0.name', 'Mona Adel')
                ->where('teachers.0.courses.0.title', 'Physics 1'));
        $this->get($this->host($a, "/courses/{$course->slug}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('teachers.0.headline', 'Physics teacher'));
    }

    public function test_photos_are_served_for_public_profiles_and_to_their_owner(): void
    {
        Storage::fake('local');
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($teacher)
            ->post($this->host($a, '/manage/teacher-profile/photo'), ['photo' => UploadedFile::fake()->image('me.png', 200, 200)])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $profile = $this->inTenant($a, fn () => TeacherProfile::query()->sole());
        $this->assertNotNull($profile->photo_file_id);

        $this->get($this->host($a, "/teacher-photos/{$profile->id}"))->assertOk();
        $this->actingAs($this->member($a, 'student'))->get($this->host($a, "/teacher-photos/{$profile->id}"))->assertNotFound();

        $this->inTenant($a, fn () => $profile->update(['is_public' => true]));
        $this->get($this->host($a, "/teacher-photos/{$profile->id}"))->assertOk();
    }

    public function test_only_academy_wide_staff_managers_edit_other_teachers(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $colleague = $this->member($a, 'teacher');
        $id = $this->membershipOf($a, $colleague)->id;

        $this->actingAs($teacher)->get($this->host($a, "/manage/teachers/{$id}"))->assertForbidden();
        $this->actingAs($teacher)->get($this->host($a, '/manage/teachers'))->assertForbidden();

        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, '/manage/teachers'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('teachers', 3));
        $this->put($this->host($a, "/manage/teachers/{$id}"), ['headline' => 'Chemistry', 'is_public' => '1', 'sort_order' => 2])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('Chemistry', $this->inTenant($a, fn () => TeacherProfile::query()->sole()->headline));

        // A student is not a teacher.
        $student = $this->membershipOf($a, $this->member($a, 'student'));
        $this->get($this->host($a, "/manage/teachers/{$student->id}"))->assertNotFound();
    }

    public function test_a_student_has_no_teacher_profile(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->member($a, 'student'))->get($this->host($a, '/manage/teacher-profile'))->assertForbidden();
    }
}
