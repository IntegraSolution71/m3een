<?php

namespace App\Modules\Learning\Services;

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
            ->withSum(['lessons as duration_seconds_sum' => fn ($q) => $q->where('status', 'published')], 'duration_seconds');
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

        return array_values($courses->map(fn (Course $c) => self::card($c, array_values($leads->get($c->id, collect())
            ->map(fn (CourseInstructor $i) => $i->membership->user->name)
            ->all())))->all());
    }

    /**
     * @param  list<string>  $teachers
     * @return array<string, mixed>
     */
    public static function card(Course $course, array $teachers = []): array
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
        ];
    }
}
