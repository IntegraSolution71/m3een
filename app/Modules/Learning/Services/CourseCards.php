<?php

namespace App\Modules\Learning\Services;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseInstructor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Course cards for the academy's public site: what a visitor needs to pick
 * a course (title, cover, category, lead teacher, lessons, total duration,
 * price and earlier price). Runs inside the academy's scope, so every
 * query here sees only that academy's rows.
 */
class CourseCards
{
    /**
     * The counts and sums a card needs, added to a course query.
     *
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    public static function withCardData(Builder $query): Builder
    {
        return $query
            ->with('category:id,name,slug')
            ->withCount(['lessons' => fn ($q) => $q->where('status', 'published')])
            ->withSum(['lessons as duration_seconds_sum' => fn ($q) => $q->where('status', 'published')], 'duration_seconds')
            ->withAvg(['reviews as rating_avg' => fn ($q) => $q->whereNull('hidden_at')], 'rating')
            ->withCount(['reviews as rating_count' => fn ($q) => $q->whereNull('hidden_at')]);
    }

    /**
     * @param  Collection<int, Course>  $courses
     * @return list<array<string, mixed>>
     */
    public static function cards(Collection $courses): array
    {
        $leads = CourseInstructor::query()
            ->whereIn('course_id', $courses->pluck('id'))
            ->where('role', 'lead')
            ->with('membership.user:id,name')
            ->get()
            ->groupBy('course_id');

        $reviews = $courses->isEmpty() ? false : AcademySettings::current()->reviews_enabled;

        return array_values($courses->map(fn (Course $c) => self::card($c, array_values($leads->get($c->id, collect())
            ->map(fn (CourseInstructor $i) => $i->membership->user->name)
            ->all()), $reviews))->all());
    }

    /**
     * @param  list<string>  $teachers
     * @return array<string, mixed>
     */
    public static function card(Course $course, array $teachers = [], ?bool $reviewsEnabled = null): array
    {
        return [
            'id' => $course->id,
            'slug' => $course->slug,
            'title' => $course->title,
            'subtitle' => $course->subtitle,
            'level' => $course->level,
            'grade' => $course->grade,
            'price_minor' => $course->price_minor,
            'compare_price_minor' => $course->compare_price_minor,
            'currency' => $course->currency,
            'is_free' => $course->isFree(),
            'cover_url' => $course->coverUrl(),
            'lessons_count' => (int) ($course->lessons_count ?? $course->lessons()->where('status', 'published')->count()),
            'duration_seconds' => (int) ($course->getAttribute('duration_seconds_sum') ?? 0),
            'category' => $course->relationLoaded('category') ? $course->category?->only(['name', 'slug']) : null,
            'teachers' => $teachers,
            'rating' => self::rating($course, $reviewsEnabled),
        ];
    }

    /**
     * Average stars (one decimal) and number of visible reviews, or null
     * when there are none or the academy turned reviews off.
     *
     * @return array{average: float, count: int}|null
     */
    public static function rating(Course $course, ?bool $enabled = null): ?array
    {
        if (! ($enabled ?? AcademySettings::current()->reviews_enabled)) {
            return null;
        }

        $count = $course->getAttribute('rating_count');
        $avg = $course->getAttribute('rating_avg');
        if ($count === null) {
            $visible = $course->reviews()->whereNull('hidden_at');
            $count = $visible->count();
            $avg = $count > 0 ? $course->reviews()->whereNull('hidden_at')->avg('rating') : null;
        }

        return (int) $count === 0 ? null : ['average' => round((float) $avg, 1), 'count' => (int) $count];
    }
}
