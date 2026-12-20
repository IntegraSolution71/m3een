<?php

namespace Tests\Feature\Courses;

use App\Models\User;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\MediaAsset;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** The moving student watermark over lesson videos (phase 2 step 13). */
class VideoWatermarkTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_the_owner_turns_it_on_and_students_get_their_name_and_email_staff_do_not(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $lesson = $this->inTenant($a, function () use ($course) {
            $asset = MediaAsset::query()->create([
                'provider' => 'fake', 'provider_library_id' => 'fake', 'provider_asset_id' => 'vid-1', 'title' => 'v', 'status' => 'ready',
            ]);

            return Lesson::query()->create([
                'course_id' => $course->id, 'section_id' => $course->sections()->firstOrFail()->id, 'title' => 'Video',
                'type' => 'video', 'position' => 9, 'media_asset_id' => $asset->id, 'status' => 'published',
            ]);
        });
        $student = User::factory()->create(['name' => 'Mona Ali', 'email' => 'mona@example.com']);
        $this->member($a, 'student', $student);
        $this->enroll($a, $course, $student);
        $url = $this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}");

        // Off by default.
        $this->actingAs($student)->get($url)->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.video.watermark', null));

        // Only settings.manage may change it.
        $this->actingAs($this->member($a, 'teacher'))->put($this->host($a, '/manage/students/video-watermark'), ['video_watermark' => true])->assertForbidden();
        $owner = $this->ownerOf($a);
        $this->actingAs($owner)->put($this->host($a, '/manage/students/video-watermark'), ['video_watermark' => true])
            ->assertSessionHas('status', 'video-watermark-saved');
        $this->assertTrue($this->inTenant($a, fn () => AcademySettings::current()->video_watermark));
        $this->actingAs($owner)->get($this->host($a, '/manage/students'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('videoWatermark', true));

        $this->actingAs($student)->get($url)->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.video.watermark', 'Mona Ali · mona@example.com'));

        // Staff previewing the course see the plain player.
        $this->actingAs($owner)->get($url)->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.video.watermark', null));
    }
}
