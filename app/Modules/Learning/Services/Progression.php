<?php

namespace App\Modules\Learning\Services;

use App\Modules\Certificates\Services\CertificateService;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use Illuminate\Support\Collection;

/**
 * Which lessons a person may open, and what completing one does.
 *
 * - Staff who may edit the course see every lesson, drafts included.
 * - Visitors and people not enrolled may open published preview lessons.
 * - Enrolled students (with access now) may open published lessons, except:
 *   drip: a lesson with drip_after_days opens that many days after the
 *         enrollment started;
 *   sequence: in a sequential course a lesson opens once every earlier
 *         published lesson is completed. Preview lessons are always open.
 */
class Progression
{
    /**
     * The course outline with a state for every lesson.
     *
     * @return array<int, array{id: string, title: string, lessons: array<int, array<string, mixed>>}>
     */
    public function outline(Course $course, ?Enrollment $enrollment, bool $staff = false): array
    {
        $sections = $this->sections($course, $staff);
        $states = $this->states($course, $sections, $enrollment, $staff);

        return $sections->map(fn (CourseSection $section) => [
            'id' => $section->id,
            'title' => $section->title,
            'lessons' => $section->lessons->map(fn (Lesson $lesson) => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'type' => $lesson->type,
                'is_preview' => $lesson->is_preview,
                'duration_seconds' => $lesson->duration_seconds,
                'status' => $lesson->status,
                ...$states[$lesson->id],
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * @return array{state: string, reason: string|null, available_at: string|null, completed: bool}
     */
    public function stateOf(Course $course, Lesson $lesson, ?Enrollment $enrollment, bool $staff = false): array
    {
        $sections = $this->sections($course, $staff);

        return $this->states($course, $sections, $enrollment, $staff)[$lesson->id]
            ?? ['state' => 'locked', 'reason' => 'unavailable', 'available_at' => null, 'completed' => false];
    }

    public function canOpen(Course $course, Lesson $lesson, ?Enrollment $enrollment, bool $staff = false): bool
    {
        return in_array($this->stateOf($course, $lesson, $enrollment, $staff)['state'], ['available', 'completed'], true);
    }

    /**
     * Records a lesson as completed and updates the enrollment's progress.
     * Completing every published lesson completes the course.
     */
    public function complete(Enrollment $enrollment, Lesson $lesson): Enrollment
    {
        $progress = LessonProgress::query()->firstOrNew([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
        ]);

        if ($progress->status !== 'completed') {
            $progress->fill(['status' => 'completed', 'completed_at' => now()])->save();
        }

        return $this->recalculate($enrollment, $lesson->id);
    }

    /** Video position reports while the student watches. */
    public function watched(Enrollment $enrollment, Lesson $lesson, int $seconds): LessonProgress
    {
        $progress = LessonProgress::query()->firstOrNew([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
        ]);

        $cap = ($lesson->duration_seconds ?? ($lesson->media_asset_id !== null ? $lesson->media()->value('duration_seconds') : null) ?? 24 * 3600) + 60;
        $progress->seconds_watched = max($progress->seconds_watched ?? 0, min(max($seconds, 0), $cap));
        $progress->save();

        $enrollment->forceFill(['last_lesson_id' => $lesson->id, 'last_activity_at' => now()])->save();

        return $progress;
    }

    public function recalculate(Enrollment $enrollment, ?string $lastLessonId = null): Enrollment
    {
        $published = Lesson::query()
            ->where('course_id', $enrollment->course_id)
            ->where('status', 'published')
            ->pluck('id');

        $done = $published->isEmpty() ? 0 : LessonProgress::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('status', 'completed')
            ->whereIn('lesson_id', $published)
            ->count();

        $percent = $published->isEmpty() ? 0 : intdiv($done * 100, $published->count());

        $enrollment->progress_percent = $percent;
        $enrollment->last_activity_at = now();
        if ($lastLessonId !== null) {
            $enrollment->last_lesson_id = $lastLessonId;
        }

        if ($percent === 100 && $enrollment->status === Enrollment::STATUS_ACTIVE) {
            $enrollment->status = Enrollment::STATUS_COMPLETED;
            $enrollment->completed_at = now();
        }

        $enrollment->save();

        if ($enrollment->completed_at !== null) {
            app(CertificateService::class)->issueOnCompletion($enrollment);
        }

        return $enrollment;
    }

    /**
     * Sections with their lessons, in order. Students see published
     * lessons only.
     *
     * @return Collection<int, CourseSection>
     */
    private function sections(Course $course, bool $staff): Collection
    {
        return $course->sections()
            ->with(['lessons' => fn ($q) => $staff ? $q : $q->where('status', 'published')])
            ->get();
    }

    /**
     * @param  Collection<int, CourseSection>  $sections
     * @return array<string, array{state: string, reason: string|null, available_at: string|null, completed: bool}>
     */
    private function states(Course $course, Collection $sections, ?Enrollment $enrollment, bool $staff): array
    {
        $completed = $enrollment === null ? collect() : LessonProgress::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('status', 'completed')
            ->pluck('lesson_id')
            ->flip();

        $hasAccess = $enrollment?->grantsAccess() ?? false;
        $now = now();
        $blockedBySequence = false;
        $states = [];

        foreach ($sections as $section) {
            foreach ($section->lessons as $lesson) {
                $isDone = $completed->has($lesson->id);
                $state = ['state' => 'available', 'reason' => null, 'available_at' => null, 'completed' => $isDone];

                if ($staff) {
                    $states[$lesson->id] = $isDone ? ['state' => 'completed'] + $state : $state;

                    continue;
                }

                if (! $hasAccess) {
                    $open = $lesson->is_preview && $course->isOpenToVisitors();
                    $states[$lesson->id] = $open ? $state : ['state' => 'locked', 'reason' => $enrollment === null ? 'enroll' : 'access_ended'] + $state;

                    continue;
                }

                if ($isDone) {
                    $states[$lesson->id] = ['state' => 'completed'] + $state;

                    continue;
                }

                if ($lesson->is_preview) {
                    $states[$lesson->id] = $state;
                } elseif ($lesson->drip_after_days !== null && ($opens = $enrollment->starts_at->copy()->addDays($lesson->drip_after_days))->greaterThan($now)) {
                    $states[$lesson->id] = ['state' => 'locked', 'reason' => 'drip', 'available_at' => $opens->toIso8601String()] + $state;
                } elseif ($course->sequential && $blockedBySequence) {
                    $states[$lesson->id] = ['state' => 'locked', 'reason' => 'sequence'] + $state;
                } else {
                    $states[$lesson->id] = $state;
                }

                // Everything after an unfinished lesson waits in a sequential course.
                $blockedBySequence = true;
            }
        }

        return $states;
    }
}
