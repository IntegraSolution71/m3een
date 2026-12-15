<?php

namespace Tests\Feature\People;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\People\Models\StudentProfile;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * School grades: the academy lists them, sign-up asks for one, courses
 * are marked for one, and the catalogue opens on the student's grade.
 */
class GradeLevelsTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private const array GRADES = ['الصف الأول الثانوي', 'الصف الثاني الثانوي', 'الصف الثالث الثانوي'];

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
    }

    public function test_the_owner_lists_grades_and_others_cannot(): void
    {
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->put($this->host($this->a, '/manage/students/grades'), ['grades' => [' الصف الأول الثانوي ', '', 'الصف الثاني الثانوي', 'الصف الأول الثانوي']])
            ->assertRedirect()->assertSessionHas('status', 'grades-saved');
        $this->assertSame(['الصف الأول الثانوي', 'الصف الثاني الثانوي'], $this->inTenant($this->a, fn () => AcademySettings::grades()));
        $this->assertSame(1, $this->inTenant($this->a, fn () => AuditLog::query()->where('action', 'people.grades_changed')->count()));

        $this->actingAs($owner)->get($this->host($this->a, '/manage/students'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('grades', ['الصف الأول الثانوي', 'الصف الثاني الثانوي']));

        $this->actingAs($owner)->put($this->host($this->a, '/manage/students/grades'), ['grades' => array_fill(0, 31, 'x')])->assertSessionHasErrors('grades');
        $this->actingAs($this->member($this->a, 'teacher'))->put($this->host($this->a, '/manage/students/grades'), ['grades' => ['x']])->assertForbidden();

        // Empty turns it off.
        $this->actingAs($owner)->put($this->host($this->a, '/manage/students/grades'), ['grades' => []])->assertRedirect();
        $this->assertSame([], $this->inTenant($this->a, fn () => AcademySettings::grades()));
    }

    public function test_sign_up_asks_for_the_grade_only_when_the_academy_has_grades(): void
    {
        $this->get($this->host($this->a, '/register'))->assertInertia(fn (AssertableInertia $p) => $p->where('grades', []));
        $this->register('one@example.com')->assertRedirect()->assertSessionHasNoErrors();

        $this->setGrades();
        auth()->logout();
        $this->get($this->host($this->a, '/register'))->assertInertia(fn (AssertableInertia $p) => $p->where('grades', self::GRADES));

        $this->register('two@example.com')->assertSessionHasErrors('grade');
        auth()->logout();
        $this->register('three@example.com', 'Grade 9')->assertSessionHasErrors('grade');
        auth()->logout();
        $this->register('four@example.com', self::GRADES[1])->assertRedirect()->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'four@example.com')->sole();
        $membership = $this->membershipOf($this->a, $user);
        $this->assertSame(self::GRADES[1], $this->inTenant($this->a, fn () => StudentProfile::query()->where('membership_id', $membership->id)->value('grade')));
        $this->assertNull(User::query()->where('email', 'two@example.com')->first());
    }

    public function test_staff_set_a_course_grade_from_the_academy_list(): void
    {
        $this->setGrades();
        $owner = $this->ownerOf($this->a);
        $course = $this->course($this->a);

        $this->actingAs($owner)->get($this->host($this->a, "/manage/courses/{$course->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('grades', self::GRADES)->where('course.grade', null));

        $payload = ['title' => $course->title, 'slug' => $course->slug, 'level' => 'all', 'language' => 'ar', 'price' => '0', 'currency' => 'EGP', 'visibility' => 'public'];
        $this->actingAs($owner)->put($this->host($this->a, "/manage/courses/{$course->id}"), [...$payload, 'grade' => 'Grade 9'])->assertSessionHasErrors('grade');
        $this->actingAs($owner)->put($this->host($this->a, "/manage/courses/{$course->id}"), [...$payload, 'grade' => self::GRADES[2]])->assertSessionHasNoErrors();
        $this->assertSame(self::GRADES[2], $this->inTenant($this->a, fn () => $course->fresh()->grade));

        // A save without the field leaves the grade as it was.
        $this->actingAs($owner)->put($this->host($this->a, "/manage/courses/{$course->id}"), $payload)->assertSessionHasNoErrors();
        $this->assertSame(self::GRADES[2], $this->inTenant($this->a, fn () => $course->fresh()->grade));

        $this->actingAs($owner)->put($this->host($this->a, "/manage/courses/{$course->id}"), [...$payload, 'grade' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->inTenant($this->a, fn () => $course->fresh()->grade));
    }

    public function test_the_catalogue_opens_on_the_students_grade(): void
    {
        $this->setGrades();
        $first = $this->course($this->a, ['slug' => 'first', 'grade' => self::GRADES[0]]);
        $second = $this->course($this->a, ['slug' => 'second', 'grade' => self::GRADES[1]]);
        $this->course($this->a, ['slug' => 'everyone']);

        $student = $this->member($this->a, 'student');
        $membership = $this->membershipOf($this->a, $student);
        $this->inTenant($this->a, fn () => StudentProfile::query()->create(['membership_id' => $membership->id, 'grade' => self::GRADES[1]]));

        $slugs = fn (AssertableInertia $p) => collect($p->toArray()['props']['courses'])->pluck('slug')->sort()->values()->all();

        // The student's own grade, plus courses for every grade.
        $this->actingAs($student)->get($this->host($this->a, '/courses'))
            ->assertInertia(function (AssertableInertia $p) use ($slugs) {
                $p->where('grade', self::GRADES[1])->where('myGrade', self::GRADES[1]);
                $this->assertSame(['everyone', 'second'], $slugs($p));
            });

        // "All grades" and another grade.
        $this->get($this->host($this->a, '/courses?grade=all'))
            ->assertInertia(function (AssertableInertia $p) use ($slugs) {
                $p->where('grade', null);
                $this->assertSame(['everyone', 'first', 'second'], $slugs($p));
            });
        $this->get($this->host($this->a, '/courses?grade='.urlencode(self::GRADES[0])))
            ->assertInertia(function (AssertableInertia $p) use ($slugs) {
                $this->assertSame(['everyone', 'first'], $slugs($p));
            });

        // Visitors see everything until they pick a grade.
        auth()->logout();
        $this->get($this->host($this->a, '/courses'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('grade', null)->where('myGrade', null)->has('courses', 3));

        // The student saves another grade as their own.
        $this->actingAs($student)->put($this->host($this->a, '/my-grade'), ['grade' => self::GRADES[0]])->assertRedirect($this->host($this->a, '/courses'));
        $this->assertSame(self::GRADES[0], $this->inTenant($this->a, fn () => StudentProfile::query()->where('membership_id', $membership->id)->value('grade')));
        $this->actingAs($student)->put($this->host($this->a, '/my-grade'), ['grade' => 'Grade 9'])->assertSessionHasErrors('grade');

        unset($first, $second);
    }

    public function test_an_academy_without_grades_shows_no_grade_filter(): void
    {
        $this->course($this->a, ['slug' => 'any']);
        $this->get($this->host($this->a, '/courses'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('grades', [])->where('grade', null)->has('courses', 1));
    }

    private function setGrades(): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['grade_levels' => self::GRADES])->save());
    }

    private function register(string $email, ?string $grade = null): TestResponse
    {
        return $this->post($this->host($this->a, '/register'), array_filter([
            'name' => 'طالب',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
            'grade' => $grade,
        ]));
    }
}
