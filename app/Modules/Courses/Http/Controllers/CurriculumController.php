<?php

namespace App\Modules\Courses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Services\CourseAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A course's sections and the order of its lessons (permission
 * courses.edit on the course).
 */
class CurriculumController extends Controller
{
    public function __construct(private readonly CourseAccess $access) {}

    public function storeSection(Request $request, Course $course): RedirectResponse
    {
        $this->authorizeEdit($request, $course);
        $data = $request->validate(['title' => ['required', 'string', 'max:200']]);

        $course->sections()->create([
            'title' => $data['title'],
            'position' => (int) $course->sections()->max('position') + 1,
        ]);

        return back()->with('status', 'section-added');
    }

    public function updateSection(Request $request, Course $course, CourseSection $section): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $section);
        $section->update($request->validate(['title' => ['required', 'string', 'max:200']]));

        return back()->with('status', 'section-saved');
    }

    public function destroySection(Request $request, Course $course, CourseSection $section): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $section);

        if ($section->lessons()->exists()) {
            return back()->withErrors(['section' => __('Move or delete the lessons in this section first.')]);
        }

        $section->delete();

        return back()->with('status', 'section-deleted');
    }

    public function storeLesson(Request $request, Course $course, CourseSection $section): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $section);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(Lesson::TYPES)],
        ]);

        $lesson = Lesson::query()->create([
            ...$data,
            'course_id' => $course->id,
            'section_id' => $section->id,
            'position' => (int) Lesson::query()->where('section_id', $section->id)->max('position') + 1,
        ]);

        return redirect()->route('manage.lessons.edit', [$course, $lesson])->with('status', 'lesson-added');
    }

    /**
     * Saves the whole order at once: sections in order, each with its
     * lessons in order. Lessons may move between sections of the course.
     */
    public function reorder(Request $request, Course $course): RedirectResponse
    {
        $this->authorizeEdit($request, $course);

        $data = $request->validate([
            'sections' => ['required', 'array', 'max:200'],
            'sections.*.id' => ['required', 'uuid', 'distinct'],
            'sections.*.lessons' => ['present', 'array', 'max:500'],
            'sections.*.lessons.*' => ['uuid', 'distinct'],
        ]);

        $sectionIds = $course->sections()->pluck('id')->map(fn ($id): string => (string) $id)->sort()->values()->all();
        $lessonIds = $course->lessons()->pluck('id')->map(fn ($id): string => (string) $id)->sort()->values()->all();
        $sections = [];
        $givenSections = [];
        $givenLessons = [];
        foreach ($data['sections'] as $section) {
            $lessons = array_map(fn ($id): string => (string) $id, $section['lessons']);
            $sections[] = ['id' => (string) $section['id'], 'lessons' => $lessons];
            $givenSections[] = (string) $section['id'];
            array_push($givenLessons, ...$lessons);
        }
        sort($givenSections);
        sort($givenLessons);

        // The new order must name exactly this course's sections and lessons.
        abort_unless($sectionIds === $givenSections && $lessonIds === $givenLessons, 422);

        DB::transaction(function () use ($sections, $course) {
            foreach ($sections as $s => $section) {
                CourseSection::query()->whereKey($section['id'])->where('course_id', $course->id)->update(['position' => $s + 1]);

                foreach ($section['lessons'] as $l => $lessonId) {
                    Lesson::query()->whereKey($lessonId)->where('course_id', $course->id)
                        ->update(['section_id' => $section['id'], 'position' => $l + 1]);
                }
            }
        });

        return back()->with('status', 'order-saved');
    }

    private function authorizeEdit(Request $request, Course $course, ?CourseSection $section = null): void
    {
        abort_unless($section === null || $section->course_id === $course->id, 404);
        abort_unless($this->access->canEdit($this->access->membership($request->user()->id), $course), 403);
    }
}
