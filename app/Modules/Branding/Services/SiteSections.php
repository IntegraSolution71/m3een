<?php

namespace App\Modules\Branding\Services;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\CourseCards;
use App\Modules\People\Http\Controllers\TeacherSiteController;
use App\Modules\People\Models\TeacherProfile;
use Illuminate\Support\Facades\DB;

/**
 * Fills a page's data sections from the academy's own records when the
 * page is shown. It runs inside the academy's scope (global scope plus
 * row-level security), so an id saved in a section that belongs to
 * another academy finds nothing.
 */
class SiteSections
{
    /**
     * One entry per block, in the same order: the data a data section
     * shows, or null for a content section.
     *
     * The hero gets data only where the website template shows it: the
     * lead teacher for Creator, the figures strip for School.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>|null>
     */
    public function resolve(array $blocks, string $template = 'classic'): array
    {
        return array_map(fn (array $block) => match ($block['type'] ?? null) {
            'hero' => $this->hero($template),
            'categories' => $this->categories((int) ($block['limit'] ?? 8)),
            'courses' => $this->courses($block),
            'teachers' => $this->teachers($block),
            'stats' => $this->stats($block['show'] ?? PageBlocks::STATS),
            default => null,
        }, $blocks);
    }

    /** @return array<string, mixed>|null */
    public function hero(string $template): ?array
    {
        return match ($template) {
            'creator' => ['lead' => $this->teachers(['limit' => 1])['teachers'][0] ?? null],
            'school' => $this->stats(PageBlocks::STATS),
            default => null,
        };
    }

    /** @return array{categories: list<array<string, mixed>>} */
    public function categories(int $limit = 8): array
    {
        return ['categories' => array_values(CourseCategory::query()
            ->withCount(['courses' => fn ($q) => $q->listed()])
            ->whereHas('courses', fn ($q) => $q->listed())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(max(1, min(12, $limit)))
            ->get()
            ->map(fn (CourseCategory $c) => [
                'name' => $c->name,
                'slug' => $c->slug,
                'courses_count' => (int) $c->getAttribute('courses_count'),
            ])->all())];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array{courses: list<array<string, mixed>>}
     */
    public function courses(array $block): array
    {
        $limit = max(1, min(12, (int) ($block['limit'] ?? 8)));
        $query = CourseCards::withCardData(Course::query()->listed());

        switch ($block['source'] ?? 'latest') {
            case 'selected':
                $ids = array_slice($block['course_ids'] ?? [], 0, 12);
                $courses = $query->whereIn('id', $ids)->get()
                    ->sortBy(fn (Course $c) => array_search($c->id, $ids, true))
                    ->values();
                break;
            case 'category':
                $courses = $query->whereHas('category', fn ($q) => $q->where('slug', (string) ($block['category'] ?? '')))
                    ->orderByDesc('published_at')->limit($limit)->get();
                break;
            default:
                $courses = $query->orderByDesc('published_at')->limit($limit)->get();
        }

        return ['courses' => CourseCards::cards($courses)];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array{teachers: list<array<string, mixed>>}
     */
    public function teachers(array $block): array
    {
        $ids = array_slice($block['teacher_ids'] ?? [], 0, 12);
        $limit = max(1, min(12, (int) ($block['limit'] ?? 8)));

        $profiles = TeacherProfile::query()
            ->where('is_public', true)
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->with('membership.user:id,name')
            ->orderBy('sort_order')
            ->limit($ids === [] ? $limit : 12)
            ->get()
            ->filter(fn (TeacherProfile $p) => $p->membership->isActive());

        if ($ids !== []) {
            $profiles = $profiles->sortBy(fn (TeacherProfile $p) => array_search($p->id, $ids, true));
        }

        $counts = CourseInstructor::query()
            ->whereIn('membership_id', $profiles->pluck('membership_id'))
            ->whereIn('course_id', Course::query()->listed()->select('id'))
            ->select('membership_id', DB::raw('count(*) as total'))
            ->groupBy('membership_id')
            ->pluck('total', 'membership_id');

        return ['teachers' => array_values($profiles->map(fn (TeacherProfile $p) => [
            ...TeacherSiteController::card($p),
            'courses_count' => (int) ($counts[$p->membership_id] ?? 0),
        ])->all())];
    }

    /**
     * Live counts only; a figure of zero is left out rather than shown.
     *
     * @param  list<string>  $show
     * @return array{stats: array<string, int>}
     */
    public function stats(array $show): array
    {
        $listed = Course::query()->listed()->select('id');
        $all = [
            'courses' => fn () => Course::query()->listed()->count(),
            'lessons' => fn () => Lesson::query()->where('status', 'published')->whereIn('course_id', $listed)->count(),
            'students' => fn () => Enrollment::query()->distinct()->count('student_membership_id'),
            'teachers' => fn () => TeacherProfile::query()->where('is_public', true)->count(),
        ];

        $stats = [];
        foreach (array_intersect(PageBlocks::STATS, $show) as $key) {
            $value = $all[$key]();
            if ($value > 0) {
                $stats[$key] = $value;
            }
        }

        return ['stats' => $stats];
    }
}
