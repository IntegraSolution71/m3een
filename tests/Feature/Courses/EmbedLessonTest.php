<?php

namespace Tests\Feature\Courses;

use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** Embed lessons (phase 2 step 14). */
class EmbedLessonTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_a_teacher_adds_an_embed_lesson_and_students_see_the_frame(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $this->actingAs($this->ownerOf($a));
        $section = $this->inTenant($a, fn () => CourseSection::query()->where('course_id', $course->id)->firstOrFail());

        $this->post($this->host($a, "/manage/courses/{$course->id}/sections/{$section->id}/lessons"), ['title' => 'Slides', 'type' => 'embed'])
            ->assertSessionHasNoErrors();
        $lesson = $this->inTenant($a, fn () => Lesson::query()->where('type', 'embed')->sole());
        $url = $this->host($a, "/manage/courses/{$course->id}/lessons/{$lesson->id}");
        $base = ['title' => 'Slides', 'section_id' => $section->id, 'body' => ''];

        // Not publishable without a link; other sites are refused.
        $this->put($url, $base + ['status' => 'published'])->assertSessionHasErrors('status');
        $this->put($url, $base + ['status' => 'draft', 'embed_url' => 'https://evil.example.com/login'])->assertSessionHasErrors('embed_url');

        $slides = 'https://docs.google.com/presentation/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit';
        $this->put($url, $base + ['status' => 'published', 'embed_url' => $slides])->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.embed_url', $slides)
            ->where('lesson.embed_src', 'https://docs.google.com/presentation/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/embed'));

        // embed_url is only for embed lessons.
        $text = $this->inTenant($a, fn () => Lesson::query()->where('type', 'text')->firstOrFail());
        $this->put($this->host($a, "/manage/courses/{$course->id}/lessons/{$text->id}"), [
            'title' => 'x', 'section_id' => $text->section_id, 'body' => 'hi', 'status' => 'draft', 'embed_url' => $slides,
        ])->assertSessionHasErrors('embed_url');

        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.type', 'embed')
                ->where('lesson.embed', 'https://docs.google.com/presentation/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/embed'));
    }
}
