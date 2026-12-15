<?php

namespace Tests\Feature\Learning;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Learning\Models\CourseReview;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Course reviews: only enrolled students rate, once per course; staff hide
 * abusive reviews, which then leave the average; the academy can turn
 * reviews off; another academy's staff cannot touch them.
 */
class CourseReviewTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_an_enrolled_student_rates_a_course_once_and_can_change_it(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);

        $this->actingAs($student)->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => 4, 'body' => 'شرح ممتاز'])
            ->assertSessionHasNoErrors();
        $this->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => 5])->assertSessionHasNoErrors();

        $review = $this->inTenant($a, fn () => CourseReview::query()->sole());
        $this->assertSame(5, $review->rating);
        $this->assertNull($review->body);

        $this->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => 6])->assertSessionHasErrors('rating');

        $this->get($this->host($a, "/courses/{$course->slug}"))->assertInertia(fn ($p) => $p
            ->where('course.rating', ['average' => 5, 'count' => 1])
            ->where('reviews.canReview', true)
            ->where('reviews.mine.rating', 5)
            ->has('reviews.items', 1)
            ->where('reviews.breakdown.5', 1));

        $this->delete($this->host($a, "/courses/{$course->slug}/review"))->assertRedirect();
        $this->assertSame(0, $this->inTenant($a, fn () => CourseReview::query()->count()));
    }

    public function test_only_students_of_the_course_can_review_it(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $outsider = $this->member($a, 'student');

        $this->actingAs($outsider)->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => 1])->assertForbidden();
        $this->get($this->host($a, "/courses/{$course->slug}"))->assertInertia(fn ($p) => $p->where('reviews.canReview', false));
        $this->assertSame(0, $this->inTenant($a, fn () => CourseReview::query()->count()));
    }

    public function test_staff_hide_a_review_and_it_leaves_the_average(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        foreach ([5, 1] as $stars) {
            $student = $this->member($a, 'student');
            $this->enroll($a, $course, $student);
            $this->actingAs($student)->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => $stars, 'body' => "Review {$stars}"]);
        }
        $bad = $this->inTenant($a, fn () => CourseReview::query()->where('rating', 1)->sole());

        $this->get($this->host($a, '/courses'))->assertInertia(fn ($p) => $p->where('courses.0.rating', ['average' => 3, 'count' => 2]));

        $owner = $this->ownerOf($a);
        $this->actingAs($owner)->get($this->host($a, '/manage/reviews'))->assertOk()->assertInertia(fn ($p) => $p->component('manage/reviews/index')->has('reviews', 2));
        $this->put($this->host($a, "/manage/reviews/{$bad->id}/visibility"), ['hidden' => true, 'reason' => 'Abusive'])->assertRedirect();

        $this->get($this->host($a, '/courses'))->assertInertia(fn ($p) => $p->where('courses.0.rating', ['average' => 5, 'count' => 1]));
        $this->get($this->host($a, "/courses/{$course->slug}"))->assertInertia(fn ($p) => $p->has('reviews.items', 1)->where('reviews.items.0.rating', 5));
        $this->get($this->host($a, '/manage/reviews?status=hidden'))->assertInertia(fn ($p) => $p->has('reviews', 1)->where('reviews.0.hidden_reason', 'Abusive'));

        // A student cannot moderate, and the list is staff-only.
        $student = $this->member($a, 'student');
        $this->actingAs($student)->put($this->host($a, "/manage/reviews/{$bad->id}/visibility"), ['hidden' => false])->assertForbidden();
        $this->get($this->host($a, '/manage/reviews'))->assertForbidden();
    }

    public function test_the_academy_can_turn_reviews_off(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student)->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => 4]);

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/reviews/settings'), ['enabled' => false])->assertRedirect();
        $this->assertFalse($this->inTenant($a, fn () => AcademySettings::current()->reviews_enabled));

        $this->actingAs($student)->get($this->host($a, "/courses/{$course->slug}"))
            ->assertInertia(fn ($p) => $p->where('reviews', null)->where('course.rating', null));
        $this->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => 2])->assertNotFound();
    }

    public function test_another_academys_staff_cannot_see_or_hide_reviews(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('beta');
        $course = $this->course($a);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student)->put($this->host($a, "/courses/{$course->slug}/review"), ['rating' => 4]);
        $review = $this->inTenant($a, fn () => CourseReview::query()->sole());

        $this->actingAs($this->ownerOf($b))->get($this->host($b, '/manage/reviews'))->assertInertia(fn ($p) => $p->has('reviews', 0));
        $this->put($this->host($b, "/manage/reviews/{$review->id}/visibility"), ['hidden' => true])->assertNotFound();
        $this->assertNull($this->inTenant($a, fn () => CourseReview::query()->sole()->hidden_at));
    }
}
