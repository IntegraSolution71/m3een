<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Learning\Models\CourseReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Course reviews: a student enrolled in a course rates it once (and may
 * change or delete their review); course staff hide abusive reviews; the
 * academy can turn reviews off.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly CourseAccess $access) {}

    public function save(Request $request, string $slug): RedirectResponse
    {
        abort_unless(AcademySettings::current()->reviews_enabled, 404);
        $course = Course::query()->where('slug', $slug)->firstOrFail();
        $me = $this->access->membership($request->user()->id) ?? abort(403);
        abort_if($this->access->enrollmentOf($me, $course) === null, 403, __('Only students of this course can review it.'));

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        $review = CourseReview::query()->firstOrNew(['course_id' => $course->id, 'student_membership_id' => $me->id]);
        $changed = $review->exists && ($review->body ?? '') !== ($data['body'] ?? '');
        $review->fill(['rating' => $data['rating'], 'body' => ($data['body'] ?? '') === '' ? null : $data['body']]);
        if ($changed && $review->hidden_at !== null) {
            // An edited review goes back up; staff can hide it again.
            $review->fill(['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null]);
        }
        $review->save();

        return back()->with('status', 'review-saved');
    }

    public function destroy(Request $request, string $slug): RedirectResponse
    {
        $course = Course::query()->where('slug', $slug)->firstOrFail();
        $me = $this->access->membership($request->user()->id) ?? abort(403);
        CourseReview::query()->where('course_id', $course->id)->where('student_membership_id', $me->id)->delete();

        return back()->with('status', 'review-deleted');
    }

    /** The latest 100 reviews of the courses this staff member can edit. */
    public function index(Request $request): Response
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($me !== null && $this->access->canCreate($me), 403);
        $courseIds = $this->access->scopeManageable(Course::query(), $me)->select('id');
        $status = $request->string('status')->toString();

        $reviews = CourseReview::query()
            ->whereIn('course_id', $courseIds)
            ->when($status === 'hidden', fn ($q) => $q->whereNotNull('hidden_at'))
            ->when($status === 'visible', fn ($q) => $q->whereNull('hidden_at'))
            ->when($request->string('rating')->toString() !== '', fn ($q) => $q->where('rating', (int) $request->string('rating')->toString()))
            ->with(['course:id,title,slug', 'student.user:id,name'])
            ->latest()
            ->limit(100)
            ->get();

        return Inertia::render('manage/reviews/index', [
            'reviews' => $reviews->map(fn (CourseReview $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'body' => $r->body,
                'course' => $r->course->only(['title', 'slug']),
                'student' => $r->student->user->name,
                'hidden' => $r->hidden_at !== null,
                'hidden_reason' => $r->hidden_reason,
                'created_at' => $r->created_at->toIso8601String(),
            ])->values(),
            'filters' => (object) array_filter(['status' => $status, 'rating' => $request->string('rating')->toString()]),
            'enabled' => AcademySettings::current()->reviews_enabled,
            'canConfigure' => $request->user()->can('settings.manage'),
        ]);
    }

    public function visibility(Request $request, CourseReview $review, AuditLogger $audit): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id) ?? abort(403);
        abort_unless($this->access->canEdit($me, $review->course), 403);
        $data = $request->validate([
            'hidden' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $before = ['hidden' => $review->hidden_at !== null];
        $review->update($data['hidden']
            ? ['hidden_at' => now(), 'hidden_by' => $me->id, 'hidden_reason' => $data['reason'] ?? null]
            : ['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null]);
        $audit->record($data['hidden'] ? 'reviews.hidden' : 'reviews.shown', $review, before: $before, after: ['hidden' => $data['hidden'], 'reason' => $data['reason'] ?? null]);

        return back()->with('status', $data['hidden'] ? 'review-hidden' : 'review-shown');
    }

    public function settings(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('settings.manage');
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        $settings = AcademySettings::current();
        $before = $settings->reviews_enabled;
        $settings->update(['reviews_enabled' => $data['enabled']]);
        $audit->record('reviews.settings_changed', $settings, before: ['enabled' => $before], after: ['enabled' => $data['enabled']]);

        return back()->with('status', 'reviews-settings-saved');
    }
}
