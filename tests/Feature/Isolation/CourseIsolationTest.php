<?php

namespace Tests\Feature\Isolation;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CoursePrerequisite;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonResource;
use App\Modules\Courses\Models\MediaAsset;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for every phase 4 course table: composite foreign keys
 * refuse cross-academy references, row-level security hides other
 * academies' rows, and every course address answers 404 for another
 * academy's ids or slugs.
 */
class CourseIsolationTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Course $courseA;

    private Course $courseB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');
        $this->courseA = $this->course($this->a, ['slug' => 'shared-slug']);
        $this->courseB = $this->course($this->b, ['slug' => 'b-only', 'title' => 'B-MARKER course']);
    }

    public function test_the_new_tables_are_tenant_tables_with_forced_row_level_security(): void
    {
        $tables = ['course_categories', 'subjects', 'media_assets', 'courses', 'course_instructors', 'course_sections',
            'lessons', 'lesson_resources', 'course_prerequisites', 'enrollments', 'lesson_progress'];

        foreach ($tables as $table) {
            $row = DB::selectOne(<<<'SQL'
                SELECT c.relrowsecurity AS rls, c.relforcerowsecurity AS forced,
                       EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'tenant_isolation') AS policy
                FROM pg_class c WHERE c.relname = ?
            SQL, [$table]);

            $this->assertNotNull($row, "{$table} is missing.");
            $this->assertTrue($row->rls && $row->forced && $row->policy, "{$table} is not protected by row-level security.");
        }
    }

    public function test_row_level_security_hides_another_academys_courses_even_without_the_app_filter(): void
    {
        $seen = $this->inTenant($this->a, fn () => DB::table('courses')->pluck('id')->all());

        $this->assertContains($this->courseA->id, $seen);
        $this->assertNotContains($this->courseB->id, $seen);

        $lessonsSeen = $this->inTenant($this->a, fn () => DB::table('lessons')->where('course_id', $this->courseB->id)->count());
        $this->assertSame(0, $lessonsSeen);
    }

    public function test_composite_keys_refuse_every_cross_academy_reference(): void
    {
        $b = $this->b;
        $bLesson = $this->lessonsOf($b, $this->courseB)[0];
        $bSection = $this->inTenant($b, fn () => CourseSection::query()->where('course_id', $this->courseB->id)->firstOrFail());
        $bMembership = $this->membershipOf($b, $this->ownerOf($b));
        $bEnrollment = $this->enroll($b, $this->courseB, $this->member($b, 'student'));
        $bCategory = $this->inTenant($b, fn () => CourseCategory::query()->create(['name' => 'B', 'slug' => 'b']));
        $bAsset = $this->inTenant($b, fn () => MediaAsset::query()->create(['provider' => 'fake', 'provider_asset_id' => 'b-vid', 'title' => 'b']));
        $bFile = $this->inTenant($b, fn () => StoredFile::query()->create([
            'disk' => 'local', 'storage_key' => "tenants/{$b->id}/lesson_resource/x.pdf", 'purpose' => 'lesson_resource', 'mime' => 'application/pdf', 'size_bytes' => 1,
        ]));

        $aLesson = $this->lessonsOf($this->a, $this->courseA)[0];
        $aSection = $this->inTenant($this->a, fn () => CourseSection::query()->where('course_id', $this->courseA->id)->firstOrFail());
        $aMembership = $this->membershipOf($this->a, $this->ownerOf($this->a));
        $aEnrollment = $this->enroll($this->a, $this->courseA, $this->member($this->a, 'student'));

        $attempts = [
            'course in B category' => fn () => Course::query()->create(['title' => 'x', 'slug' => 'x1', 'category_id' => $bCategory->id]),
            'course owned by B member' => fn () => Course::query()->create(['title' => 'x', 'slug' => 'x2', 'owner_membership_id' => $bMembership->id]),
            'course cover from B' => fn () => Course::query()->create(['title' => 'x', 'slug' => 'x3', 'cover_file_id' => $bFile->id]),
            'instructor from B' => fn () => CourseInstructor::query()->create(['course_id' => $this->courseA->id, 'membership_id' => $bMembership->id]),
            'instructor on B course' => fn () => CourseInstructor::query()->create(['course_id' => $this->courseB->id, 'membership_id' => $aMembership->id]),
            'section of B course' => fn () => CourseSection::query()->create(['course_id' => $this->courseB->id, 'title' => 'x']),
            'lesson in B course' => fn () => Lesson::query()->create(['course_id' => $this->courseB->id, 'section_id' => $bSection->id, 'title' => 'x', 'type' => 'text']),
            'lesson in B section' => fn () => Lesson::query()->create(['course_id' => $this->courseA->id, 'section_id' => $bSection->id, 'title' => 'x', 'type' => 'text']),
            'lesson with B video' => fn () => Lesson::query()->create(['course_id' => $this->courseA->id, 'section_id' => $aSection->id, 'title' => 'x', 'type' => 'video', 'media_asset_id' => $bAsset->id]),
            'lesson with B file' => fn () => Lesson::query()->create(['course_id' => $this->courseA->id, 'section_id' => $aSection->id, 'title' => 'x', 'type' => 'file', 'file_id' => $bFile->id]),
            'resource with B file' => fn () => LessonResource::query()->create(['lesson_id' => $aLesson->id, 'file_id' => $bFile->id, 'title' => 'x']),
            'resource on B lesson' => fn () => LessonResource::query()->create(['lesson_id' => $bLesson->id, 'file_id' => $bFile->id, 'title' => 'x']),
            'prerequisite in B' => fn () => CoursePrerequisite::query()->create(['course_id' => $this->courseA->id, 'required_course_id' => $this->courseB->id]),
            'enrollment in B course' => fn () => Enrollment::query()->create(['course_id' => $this->courseB->id, 'student_membership_id' => $aMembership->id, 'source' => 'manual', 'starts_at' => now()]),
            'enrollment of B member' => fn () => Enrollment::query()->create(['course_id' => $this->courseA->id, 'student_membership_id' => $bMembership->id, 'source' => 'manual', 'starts_at' => now()]),
            'progress on B lesson' => fn () => LessonProgress::query()->create(['enrollment_id' => $aEnrollment->id, 'lesson_id' => $bLesson->id]),
            'progress of B enrollment' => fn () => LessonProgress::query()->create(['enrollment_id' => $bEnrollment->id, 'lesson_id' => $aLesson->id]),
        ];

        foreach ($attempts as $what => $write) {
            try {
                $this->inTenant($this->a, $write);
                $this->fail("Accepted a cross-academy reference: {$what}.");
            } catch (QueryException $e) {
                $this->assertSame('23503', $e->getCode(), "{$what}: ".$e->getMessage());
            }
        }
    }

    public function test_a_lesson_cannot_sit_in_a_section_of_another_course_of_the_same_academy(): void
    {
        $other = $this->course($this->a);
        $otherSection = $this->inTenant($this->a, fn () => CourseSection::query()->where('course_id', $other->id)->firstOrFail());

        $this->expectException(QueryException::class);
        $this->inTenant($this->a, fn () => Lesson::query()->create([
            'course_id' => $this->courseA->id, 'section_id' => $otherSection->id, 'title' => 'x', 'type' => 'text',
        ]));
    }

    public function test_every_manage_route_with_a_course_id_answers_404_for_another_academys_course(): void
    {
        $owner = $this->ownerOf($this->a);
        $bLesson = $this->lessonsOf($this->b, $this->courseB)[0];
        $bSection = $this->inTenant($this->b, fn () => CourseSection::query()->where('course_id', $this->courseB->id)->firstOrFail());
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'manage/courses/{course}')) {
                continue;
            }

            $uri = strtr($route->uri(), [
                '{course}' => $this->courseB->id,
                '{section}' => $bSection->id,
                '{lesson}' => $bLesson->id,
                '{resource}' => $bLesson->id,
                '{instructor}' => $bLesson->id,
                '{enrollment}' => $bLesson->id,
            ]);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->actingAs($owner)->call($method, $this->host($this->a, '/'.$uri), ['title' => 'x', 'status' => 'published']);
                $this->assertSame(404, $response->status(), "{$method} /{$uri} answered {$response->status()} for another academy's course.");
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(20, $checked);
    }

    public function test_the_catalogue_and_player_never_show_another_academys_course(): void
    {
        $bLesson = $this->lessonsOf($this->b, $this->courseB)[0];

        $this->get($this->host($this->a, '/courses'))->assertOk()->assertDontSee('B-MARKER');
        $this->get($this->host($this->a, '/courses/b-only'))->assertNotFound();
        $this->get($this->host($this->a, "/learn/b-only/lessons/{$bLesson->id}"))->assertNotFound();
        $this->get($this->host($this->a, "/learn/shared-slug/lessons/{$bLesson->id}"))->assertNotFound();
        $this->get($this->host($this->a, "/course-covers/{$this->courseB->id}"))->assertNotFound();

        // The same slug in two academies is two different courses.
        $this->course($this->b, ['slug' => 'shared-slug', 'title' => 'B-MARKER twin']);
        $this->get($this->host($this->a, '/courses/shared-slug'))->assertOk()->assertDontSee('B-MARKER');
    }

    public function test_a_lesson_file_of_another_academy_is_not_found_even_for_its_enrolled_student(): void
    {
        Storage::fake('local');
        $bOwner = $this->ownerOf($this->b);
        $bLesson = $this->lessonsOf($this->b, $this->courseB)[0];

        $this->actingAs($bOwner)
            ->post($this->host($this->b, "/manage/courses/{$this->courseB->id}/lessons/{$bLesson->id}/resources"), [
                'title' => 'Worksheet', 'file' => UploadedFile::fake()->create('sheet.pdf', 10, 'application/pdf'),
            ])->assertRedirect()->assertSessionHasNoErrors();
        $file = $this->inTenant($this->b, fn () => StoredFile::query()->where('purpose', 'lesson_resource')->sole());
        $this->assertStringStartsWith("tenants/{$this->b->id}/", $file->storage_key);

        // B's owner (staff on B) fetches it on B's host...
        $this->get($this->host($this->b, "/learn/files/{$file->id}"))->assertOk();

        // ...but the same id on A's host is not found, for anyone.
        $this->get($this->host($this->a, "/learn/files/{$file->id}"))->assertNotFound();
        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, "/learn/files/{$file->id}"))->assertNotFound();
    }

    public function test_lesson_files_need_access_to_the_lesson(): void
    {
        Storage::fake('local');
        $lesson = $this->lessonsOf($this->a, $this->courseA)[1];

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/courses/{$this->courseA->id}/lessons/{$lesson->id}/resources"), [
                'file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            ])->assertRedirect()->assertSessionHasNoErrors();
        $file = $this->inTenant($this->a, fn () => StoredFile::query()->where('purpose', 'lesson_resource')->sole());

        $student = $this->member($this->a, 'student');
        $this->actingAs($student)->get($this->host($this->a, "/learn/files/{$file->id}"))->assertForbidden();

        $this->enroll($this->a, $this->courseA, $student);
        $this->get($this->host($this->a, "/learn/files/{$file->id}"))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_my_courses_lists_only_this_academys_enrollments_for_a_person_in_both(): void
    {
        $student = $this->member($this->a, 'student');
        $this->member($this->b, 'student', $student);
        $this->enroll($this->a, $this->courseA, $student);
        $this->enroll($this->b, $this->courseB, $student);

        $this->actingAs($student)->get($this->host($this->a, '/learn'))
            ->assertOk()
            ->assertDontSee('B-MARKER')
            ->assertSee($this->courseA->slug);
    }
}
