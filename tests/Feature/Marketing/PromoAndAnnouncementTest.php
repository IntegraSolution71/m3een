<?php

namespace Tests\Feature\Marketing;

use App\Modules\Branding\Models\AcademySettings;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * A course's promo video (YouTube or Vimeo only, embedded as a player)
 * and the academy's announcement bar (marketers only, ends on its own).
 */
class PromoAndAnnouncementTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_a_course_shows_its_promo_video_as_a_player(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $owner = $this->ownerOf($a);
        $details = [
            'title' => 'Course', 'slug' => 'course-x', 'level' => 'beginner', 'language' => 'ar',
            'price' => '0', 'currency' => 'EGP', 'visibility' => 'public',
        ];

        $this->actingAs($owner)->put($this->host($a, "/manage/courses/{$course->id}"), [...$details, 'promo_video_url' => 'https://example.com/v.mp4'])
            ->assertSessionHasErrors('promo_video_url');
        $this->put($this->host($a, "/manage/courses/{$course->id}"), [...$details, 'promo_video_url' => 'https://youtu.be/dQw4w9WgXcQ'])
            ->assertSessionHasNoErrors();
        $this->get($this->host($a, "/manage/courses/{$course->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('course.promo_video_url', 'https://youtu.be/dQw4w9WgXcQ'));

        $this->app['auth']->forgetGuards();
        $this->get($this->host($a, '/courses/course-x'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('course.promo_video', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0'));

        // Clearing it removes the player.
        $this->actingAs($owner)->put($this->host($a, "/manage/courses/{$course->id}"), [...$details, 'promo_video_url' => ''])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->get($this->host($a, '/courses/course-x'))->assertInertia(fn (AssertableInertia $p) => $p->where('course.promo_video', null));
    }

    public function test_marketers_run_the_announcement_bar_until_it_ends(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->put($this->host($a, '/manage/marketing/announcement'), ['text' => 'Ramadan offer: 20% off', 'url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('url');
        $this->put($this->host($a, '/manage/marketing/announcement'), ['text' => 'Ramadan offer: 20% off', 'url' => '/courses', 'until' => now()->addDay()->toIso8601String()])
            ->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();
        $this->get($this->host($a, '/'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('brand.announcement.text', 'Ramadan offer: 20% off')->where('brand.announcement.url', '/courses'));

        // After its end time the bar is gone without anyone touching it.
        $this->travel(2)->days();
        $this->get($this->host($a, '/'))->assertInertia(fn (AssertableInertia $p) => $p->where('brand.announcement', null));
        $this->travelBack();

        // Empty text removes it; other people cannot change it.
        $this->actingAs($owner)->put($this->host($a, '/manage/marketing/announcement'), ['text' => 'Open day'])->assertSessionHasNoErrors();
        $this->actingAs($this->member($a, 'student'))->put($this->host($a, '/manage/marketing/announcement'), ['text' => 'Hacked'])->assertForbidden();
        $this->actingAs($owner)->put($this->host($a, '/manage/marketing/announcement'), ['text' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->inTenant($a, fn () => AcademySettings::current()->announcement_text));
    }
}
