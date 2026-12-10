<?php

namespace Tests\Feature\Courses;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Creating and managing courses, and who may do what (roles matrix:
 * courses.edit and courses.publish with their scopes).
 */
class CourseManagementTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private function details(array $overrides = []): array
    {
        return [
            'title' => 'أساسيات البرمجة',
            'slug' => 'programming-basics',
            'subtitle' => 'ابدأ من الصفر',
            'description' => "سطر أول\nسطر ثانٍ",
            'level' => 'beginner',
            'language' => 'ar',
            'sequential' => '1',
            'access_days' => 90,
            'price' => '250.50',
            'currency' => 'EGP',
            'visibility' => 'public',
            ...$overrides,
        ];
    }

    public function test_an_owner_creates_a_course_with_a_first_section_and_is_its_lead_teacher(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $response = $this->actingAs($owner)->post($this->host($a, '/manage/courses'), ['title' => 'أساسيات البرمجة']);

        $course = $this->inTenant($a, fn () => Course::query()->sole());
        $response->assertRedirect($this->host($a, "/manage/courses/{$course->id}"));

        $this->assertSame('draft', $course->status);
        $this->assertSame('أساسيات-البرمجة', $course->slug);
        $this->assertSame(0, $course->price_minor);
        $this->assertSame(1, $this->inTenant($a, fn () => CourseSection::query()->where('course_id', $course->id)->count()));
        $this->assertSame('lead', $this->inTenant($a, fn () => CourseInstructor::query()->where('course_id', $course->id)->sole()->role));

        $this->get($this->host($a, "/manage/courses/{$course->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('manage/courses/edit')
                ->where('course.title', 'أساسيات البرمجة')
                ->where('canPublish', true)
                ->has('outline', 1));
    }

    public function test_the_owner_saves_details_price_and_prerequisites(): void
    {
        $a = $this->academy('alpha');
        $required = $this->course($a, ['title' => 'Intro']);
        $course = $this->course($a, ['status' => 'draft']);

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, "/manage/courses/{$course->id}"), $this->details(['prerequisites' => [$required->id]]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $course = $this->inTenant($a, fn () => Course::query()->findOrFail($course->id));
        $this->assertSame(25050, $course->price_minor);
        $this->assertTrue($course->sequential);
        $this->assertSame(90, $course->access_days);
        $this->assertSame('programming-basics', $course->slug);
        $this->assertSame([$required->id], $this->inTenant($a, fn () => $course->prerequisites()->pluck('courses.id')->all()));
    }

    public function test_a_course_cannot_require_itself(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, "/manage/courses/{$course->id}"), $this->details(['prerequisites' => [$course->id]]))
            ->assertSessionHasErrors('prerequisites.0');
    }

    public function test_a_teacher_edits_their_own_course_but_cannot_set_its_price_or_publish_it(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($teacher)->post($this->host($a, '/manage/courses'), ['title' => 'My course'])->assertRedirect();
        $course = $this->inTenant($a, fn () => Course::query()->sole());

        $this->put($this->host($a, "/manage/courses/{$course->id}"), $this->details(['price' => '999']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inTenant($a, fn () => Course::query()->sole()->price_minor), 'A teacher has no courses.publish, so the price is ignored.');

        $this->put($this->host($a, "/manage/courses/{$course->id}/status"), ['status' => 'published'])->assertForbidden();
    }

    public function test_a_teacher_cannot_open_another_teachers_course(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($teacher)->get($this->host($a, "/manage/courses/{$course->id}"))->assertForbidden();
        $this->put($this->host($a, "/manage/courses/{$course->id}"), $this->details())->assertForbidden();

        $this->get($this->host($a, '/manage/courses'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('courses', 0));
    }

    public function test_a_teacher_made_lead_teacher_by_the_owner_may_edit_the_course(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, "/manage/courses/{$course->id}/instructors"), ['email' => $teacher->email, 'role' => 'lead'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($teacher)->get($this->host($a, "/manage/courses/{$course->id}"))->assertOk();
        $this->get($this->host($a, '/manage/courses'))->assertInertia(fn (AssertableInertia $p) => $p->has('courses', 1));
    }

    public function test_a_student_cannot_manage_courses(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $student = $this->member($a, 'student');

        $this->actingAs($student)->get($this->host($a, '/manage/courses'))->assertForbidden();
        $this->post($this->host($a, '/manage/courses'), ['title' => 'x'])->assertForbidden();
        $this->get($this->host($a, "/manage/courses/{$course->id}"))->assertForbidden();
    }

    public function test_a_course_is_published_only_with_a_published_lesson(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['status' => 'draft'], lessons: 0);
        $this->actingAs($this->ownerOf($a));

        $this->put($this->host($a, "/manage/courses/{$course->id}/status"), ['status' => 'published'])
            ->assertSessionHasErrors('status');

        $section = $this->inTenant($a, fn () => CourseSection::query()->where('course_id', $course->id)->sole());
        $this->post($this->host($a, "/manage/courses/{$course->id}/sections/{$section->id}/lessons"), ['title' => 'مقدمة', 'type' => 'text'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $lesson = $this->inTenant($a, fn () => Lesson::query()->sole());

        // A text lesson needs its text before it can be published.
        $this->put($this->host($a, "/manage/courses/{$course->id}/lessons/{$lesson->id}"), [
            'title' => 'مقدمة', 'section_id' => $section->id, 'status' => 'published', 'body' => '',
        ])->assertSessionHasErrors('status');

        $this->put($this->host($a, "/manage/courses/{$course->id}/lessons/{$lesson->id}"), [
            'title' => 'مقدمة', 'section_id' => $section->id, 'status' => 'published', 'body' => 'أهلا بكم', 'is_preview' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->put($this->host($a, "/manage/courses/{$course->id}/status"), ['status' => 'published'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $published = $this->inTenant($a, fn () => Course::query()->sole());
        $this->assertSame('published', $published->status);
        $this->assertNotNull($published->published_at);
        $this->assertTrue($this->inTenant($a, fn () => Lesson::query()->sole()->is_preview));
    }

    public function test_reordering_moves_lessons_between_sections_and_refuses_foreign_ids(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, lessons: 3);
        $other = $this->course($a, lessons: 1);
        [$l1, $l2, $l3] = $this->lessonsOf($a, $course);
        $this->actingAs($this->ownerOf($a));

        $this->post($this->host($a, "/manage/courses/{$course->id}/sections"), ['title' => 'Part 2'])->assertRedirect()->assertSessionHasNoErrors();
        [$s1, $s2] = $this->inTenant($a, fn () => CourseSection::query()->where('course_id', $course->id)->orderBy('position')->get()->all());

        $this->put($this->host($a, "/manage/courses/{$course->id}/order"), ['sections' => [
            ['id' => $s2->id, 'lessons' => [$l3->id]],
            ['id' => $s1->id, 'lessons' => [$l2->id, $l1->id]],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $l3 = $this->inTenant($a, fn () => Lesson::query()->findOrFail($l3->id));
        $this->assertSame($s2->id, $l3->section_id);
        $this->assertSame(1, $this->inTenant($a, fn () => CourseSection::query()->findOrFail($s2->id)->position));
        $this->assertSame(2, $this->inTenant($a, fn () => Lesson::query()->findOrFail($l1->id)->position));

        // A lesson of another course in the list is refused.
        $foreign = $this->lessonsOf($a, $other)[0];
        $this->put($this->host($a, "/manage/courses/{$course->id}/order"), ['sections' => [
            ['id' => $s1->id, 'lessons' => [$l1->id, $l2->id, $foreign->id]],
            ['id' => $s2->id, 'lessons' => [$l3->id]],
        ]])->assertStatus(422);
    }

    public function test_a_lesson_cannot_be_edited_through_another_courses_address(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $other = $this->course($a);
        $lesson = $this->lessonsOf($a, $other)[0];

        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, "/manage/courses/{$course->id}/lessons/{$lesson->id}"))
            ->assertNotFound();
    }

    public function test_cover_upload_is_stored_under_the_academy_prefix(): void
    {
        Storage::fake('local');
        $a = $this->academy('alpha');
        $course = $this->course($a);

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, "/manage/courses/{$course->id}/cover"), ['file' => UploadedFile::fake()->image('cover.png', 800, 450)])
            ->assertRedirect()->assertSessionHasNoErrors();

        $cover = $this->inTenant($a, fn () => Course::query()->findOrFail($course->id)->cover);
        $this->assertStringStartsWith("tenants/{$a->id}/course_cover/", $cover->storage_key);
        Storage::disk('local')->assertExists($cover->storage_key);

        $this->get($this->host($a, "/course-covers/{$course->id}"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_a_course_with_students_is_archived_not_deleted(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $this->enroll($a, $course, $this->member($a, 'student'));

        $this->actingAs($this->ownerOf($a))
            ->delete($this->host($a, "/manage/courses/{$course->id}"))
            ->assertSessionHasErrors('course');

        $this->assertNotNull($this->inTenant($a, fn () => Course::query()->find($course->id)));
    }

    public function test_categories_and_subjects_are_managed_by_the_owner(): void
    {
        $a = $this->academy('alpha', Tenant::TYPE_INDIVIDUAL);
        $this->actingAs($this->ownerOf($a));

        $this->post($this->host($a, '/manage/courses/categories'), ['name' => 'اللغات'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($this->host($a, '/manage/courses/subjects'), ['name' => 'الرياضيات'])->assertRedirect()->assertSessionHasNoErrors();

        $this->get($this->host($a, '/manage/courses/categories'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('categories.0.name', 'اللغات')
                ->where('categories.0.slug', 'اللغات')
                ->where('subjects.0.name', 'الرياضيات'));

        $this->actingAs($this->member($a, 'teaching_assistant'))
            ->post($this->host($a, '/manage/courses/categories'), ['name' => 'x'])
            ->assertForbidden();
    }
}
