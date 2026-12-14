<?php

namespace Tests\Feature\Academy;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\People\Models\TeacherProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The academy website template: section-based homepage, data sections that
 * read only the academy's own records, the course page lists and earlier
 * price, teacher profiles, the catalogue filters, the homepage cover image,
 * and the academy dashboard. Each academy must look like its own site and
 * never show another academy's data.
 */
class AcademyTemplateTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_a_new_academy_gets_the_full_homepage_template(): void
    {
        $a = $this->academy('alpha');

        $this->get($this->host($a))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/page')
            ->where('page.blocks.0.type', 'hero')
            ->where('page.blocks.1.type', 'categories')
            ->where('page.blocks.2.type', 'courses')
            ->where('page.blocks.3.type', 'teachers')
            ->has('sectionData', count($p->toArray()['props']['page']['blocks']))
            ->has('siteNav'));
    }

    public function test_two_academies_show_their_own_brand_sections_and_courses(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $aCourse = $this->course($a, ['title' => 'Alpha course']);
        $bCourse = $this->course($b, ['title' => 'Bravo course']);
        $this->inTenant($a, fn () => AcademySettings::query()->sole()->update(['primary_color' => '#0F766E', 'secondary_color' => '#7C3AED']));
        $this->inTenant($b, fn () => AcademySettings::query()->sole()->update(['primary_color' => '#B91C1C']));

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/pages/home/ar'), [
            'title' => 'الرئيسية', 'status' => 'published',
            'blocks' => [['type' => 'courses', 'heading' => 'دوراتنا', 'source' => 'latest', 'limit' => 6]],
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('brand.colors.primary', '#0F766E')
            ->where('brand.colors.secondary', '#7C3AED')
            ->where('page.blocks.0.heading', 'دوراتنا')
            ->has('sectionData.0.courses', 1)
            ->where('sectionData.0.courses.0.title', 'Alpha course'));

        $this->get($this->host($b))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('brand.colors.primary', '#B91C1C')
            ->where('page.blocks.0.type', 'hero')
            ->where('sectionData.2.courses.0.title', 'Bravo course')
            ->has('sectionData.2.courses', 1));

        $this->assertNotSame($aCourse->id, $bCourse->id);
    }

    public function test_data_sections_never_show_another_academys_courses_teachers_or_categories(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $mine = $this->course($a, ['title' => 'Mine']);
        $theirs = $this->course($b, ['title' => 'Theirs']);
        $bOwner = $this->membershipOf($b, $this->ownerOf($b));
        $theirProfile = $this->inTenant($b, fn () => TeacherProfile::query()->create(['membership_id' => $bOwner->id, 'is_public' => true]));
        $this->inTenant($b, fn () => CourseCategory::query()->create(['name' => 'Bravo only', 'slug' => 'bravo-only']));

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/pages/home/ar'), [
            'title' => 'x', 'status' => 'published',
            'blocks' => [
                ['type' => 'courses', 'source' => 'selected', 'course_ids' => [$theirs->id, $mine->id]],
                ['type' => 'teachers', 'teacher_ids' => [$theirProfile->id]],
                ['type' => 'categories'],
                ['type' => 'courses', 'source' => 'category', 'category' => 'bravo-only'],
            ],
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('sectionData.0.courses', 1)
            ->where('sectionData.0.courses.0.title', 'Mine')
            ->has('sectionData.1.teachers', 0)
            ->has('sectionData.2.categories', 0)
            ->has('sectionData.3.courses', 0)
            ->has('siteNav.categories', 0));

        // Another academy's teacher page is not reachable on this host.
        $this->get($this->host($a, "/teachers/{$theirProfile->id}"))->assertNotFound();
    }

    public function test_unknown_sections_and_too_many_sections_are_refused(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->from($this->host($a, '/manage/pages/home/ar/edit'))
            ->put($this->host($a, '/manage/pages/home/ar'), ['title' => 'x', 'status' => 'published', 'blocks' => [['type' => 'html', 'body' => '<script>']]])
            ->assertSessionHasErrors('blocks.0.type');

        $this->put($this->host($a, '/manage/pages/home/ar'), [
            'title' => 'x', 'status' => 'published',
            'blocks' => array_fill(0, 21, ['type' => 'text', 'body' => 'x']),
        ])->assertSessionHasErrors('blocks');

        $this->put($this->host($a, '/manage/pages/home/ar'), [
            'title' => 'x', 'status' => 'published',
            'blocks' => [['type' => 'courses', 'source' => 'selected', 'course_ids' => ['not-a-uuid']]],
        ])->assertSessionHasErrors('blocks.0.course_ids.0');
    }

    public function test_hidden_sections_and_promos_outside_their_dates_are_not_shown(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/pages/home/ar'), [
            'title' => 'x', 'status' => 'published',
            'blocks' => [
                ['type' => 'text', 'heading' => 'Hidden', 'hidden' => true],
                ['type' => 'promo', 'heading' => 'Old offer', 'ends_on' => now()->subDay()->toDateString()],
                ['type' => 'promo', 'heading' => 'Future offer', 'starts_on' => now()->addDays(3)->toDateString()],
                ['type' => 'promo', 'placement' => 'bar', 'heading' => 'Live offer', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addDay()->toDateString()],
                ['type' => 'testimonials', 'testimonials' => [['quote' => 'Great', 'name' => 'Sara', 'role' => 'Student'], ['quote' => '', 'name' => 'No quote']]],
            ],
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('page.blocks', 2)
            ->where('page.blocks.0.heading', 'Live offer')
            ->where('page.blocks.1.type', 'testimonials')
            ->has('page.blocks.1.testimonials', 1));
    }

    public function test_the_course_page_shows_outcomes_and_an_earlier_price_above_the_price(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $owner = $this->ownerOf($a);
        $details = [
            'title' => 'Course', 'slug' => 'course-x', 'level' => 'beginner', 'language' => 'ar',
            'price' => '200', 'currency' => 'EGP', 'visibility' => 'public',
        ];

        $this->actingAs($owner)->from($this->host($a, "/manage/courses/{$course->id}"))
            ->put($this->host($a, "/manage/courses/{$course->id}"), [...$details, 'compare_price' => '150'])
            ->assertSessionHasErrors('compare_price');

        $this->put($this->host($a, "/manage/courses/{$course->id}"), [
            ...$details,
            'compare_price' => '300',
            'outcomes' => ['Build a website', '  ', 'Deploy it'],
            'requirements' => ['A laptop'],
            'audience' => ['Beginners'],
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get($this->host($a, '/courses/course-x'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/course')
            ->where('course.price_minor', 20000)
            ->where('course.compare_price_minor', 30000)
            ->where('course.outcomes', ['Build a website', 'Deploy it'])
            ->where('course.requirements', ['A laptop'])
            ->where('course.audience', ['Beginners']));
    }

    public function test_only_public_active_teachers_have_a_profile_page(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['title' => 'Taught course']);
        $owner = $this->membershipOf($a, $this->ownerOf($a));
        $teacher = $this->member($a, 'teacher');
        $public = $this->inTenant($a, fn () => TeacherProfile::query()->create(['membership_id' => $owner->id, 'headline' => 'Math teacher', 'is_public' => true]));
        $private = $this->inTenant($a, fn () => TeacherProfile::query()->create(['membership_id' => $this->membershipOf($a, $teacher)->id, 'is_public' => false]));

        $this->get($this->host($a, "/teachers/{$public->id}"))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/teacher')
            ->where('teacher.headline', 'Math teacher')
            ->where('courses.0.title', $course->title));

        $this->get($this->host($a, "/teachers/{$private->id}"))->assertNotFound();
    }

    public function test_the_catalogue_filters_by_price_and_sorts(): void
    {
        $a = $this->academy('alpha');
        $this->course($a, ['title' => 'Free one', 'price_minor' => 0]);
        $this->course($a, ['title' => 'Cheap', 'price_minor' => 1000]);
        $this->course($a, ['title' => 'Dear', 'price_minor' => 9000]);
        $this->course($a, ['title' => 'Hidden draft', 'status' => 'draft', 'price_minor' => 500]);

        $this->get($this->host($a, '/courses?price=free'))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('courses', 1)
            ->where('courses.0.title', 'Free one'));

        $this->get($this->host($a, '/courses?price=paid&sort=price_desc'))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('courses', 2)
            ->where('courses.0.title', 'Dear')
            ->where('courses.1.title', 'Cheap'));

        $this->get($this->host($a, '/courses?sort=nonsense'))->assertSessionHasErrors('sort');
    }

    public function test_the_homepage_cover_image_is_kept_in_the_academys_files(): void
    {
        Storage::fake('local');
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, '/manage/branding/hero'), ['file' => UploadedFile::fake()->image('hero.jpg', 1600, 600)])
            ->assertSessionHasNoErrors();

        $file = $this->inTenant($a, fn () => AcademySettings::query()->sole()->heroImage);
        $this->assertStringStartsWith("tenants/{$a->id}/", $file->storage_key);

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, '/manage/branding/hero'), ['file' => UploadedFile::fake()->image('tiny.jpg', 200, 100)])
            ->assertSessionHasErrors('file');

        $this->app['auth']->forgetGuards();
        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $p) => $p->where('brand.heroImageUrl', "/brand-assets/{$file->id}"));
        $this->get($this->host($b, "/brand-assets/{$file->id}"))->assertNotFound();
    }

    public function test_the_dashboard_shows_a_students_own_learning_and_no_staff_overview(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $course = $this->course($a, ['title' => 'My course']);
        $other = $this->course($a, ['title' => 'Not mine']);
        $student = $this->member($a, 'student');
        $classmate = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->enroll($a, $other, $classmate);
        // The same person studies in another academy; that must not show here.
        $this->member($b, 'student', $student);
        $this->enroll($b, $this->course($b, ['title' => 'Elsewhere']), $student);

        $this->actingAs($student)->get($this->host($a, '/dashboard'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('dashboard')
            ->has('learning', 1)
            ->where('learning.0.course.title', 'My course')
            ->where('learning.0.progress_percent', 0)
            ->where('certificatesCount', 0)
            ->where('overview', null)
            ->where('setup', null));
    }

    public function test_the_owner_sees_the_academy_overview_and_setup_checklist(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $course = $this->course($a);
        $this->course($a, ['status' => 'draft']);
        $this->enroll($a, $course, $this->member($a, 'student'));
        $this->course($b);
        $this->course($b);
        $this->enroll($b, $this->course($b), $this->member($b, 'student'));

        $this->actingAs($this->ownerOf($a))->get($this->host($a, '/dashboard'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('overview.courses', 1)
            ->where('overview.drafts', 1)
            ->where('overview.students', 1)
            ->where('overview.newEnrollments', 1)
            ->where('setup', [
                ['key' => 'logo', 'done' => false],
                ['key' => 'homepage', 'done' => true],
                ['key' => 'course', 'done' => true],
                ['key' => 'payments', 'done' => false],
            ]));
    }

    public function test_a_teacher_without_academy_wide_rights_gets_no_overview(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($teacher)->get($this->host($a, '/dashboard'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('overview', null)
            ->where('setup', null)
            ->has('learning', 0));
    }

    public function test_the_page_title_is_the_academys_name_not_m3een(): void
    {
        $a = $this->academy('alpha');
        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $p) => $p->where('name', 'Alpha Academy'));
    }

    public function test_each_academy_has_its_own_sitemap_and_robots_file(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $mine = $this->course($a, ['slug' => 'alpha-course']);
        $this->course($a, ['slug' => 'alpha-draft', 'status' => 'draft']);
        $this->course($b, ['slug' => 'bravo-course']);

        $sitemap = $this->get($this->host($a, '/sitemap.xml'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->getContent();
        $this->assertStringContainsString('/courses/alpha-course</loc>', $sitemap);
        $this->assertStringNotContainsString('alpha-draft', $sitemap);
        $this->assertStringNotContainsString('bravo-course', $sitemap);
        $this->assertNotNull($mine);

        $this->get($this->host($a, '/robots.txt'))->assertOk()->assertSee('Disallow: /manage')->assertSee('/sitemap.xml');
        $this->get($this->admin('/robots.txt'))->assertOk()->assertSee('Disallow: /');
        $this->get($this->admin('/sitemap.xml'))->assertNotFound();
    }
}
