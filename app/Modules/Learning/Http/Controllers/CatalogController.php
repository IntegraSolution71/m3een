<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\PageViews;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\BundleItem;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\Subject;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Learning\Models\CourseReview;
use App\Modules\Learning\Services\CourseCards;
use App\Modules\Learning\Services\EnrollmentService;
use App\Modules\Learning\Services\Progression;
use App\Modules\Payments\Services\CheckoutService;
use App\Modules\People\Http\Controllers\TeacherSiteController;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\People\Services\Guardians;
use App\Support\Video\VideoEmbed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The academy's public course catalogue, a course's page, and enrolling
 * in a free course. Everything is in the academy's own brand.
 */
class CatalogController extends Controller
{
    public function __construct(private readonly CourseAccess $access) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80'],
            'subject' => ['nullable', 'string', 'max:80'],
            'level' => ['nullable', Rule::in(Course::LEVELS)],
            'price' => ['nullable', Rule::in(['free', 'paid'])],
            'sort' => ['nullable', Rule::in(['newest', 'price_asc', 'price_desc', 'title'])],
            'grade' => ['nullable', 'string', 'max:80'],
        ]);

        // School grades: the catalogue opens on the student's own grade
        // ("all" shows every grade). Courses with no grade show for all.
        $grades = AcademySettings::grades();
        $myGrade = null;
        if ($grades !== [] && $request->user() !== null) {
            $me = $this->access->membership($request->user()->id);
            $myGrade = $me !== null ? StudentProfile::query()->where('membership_id', $me->id)->value('grade') : null;
            $myGrade = in_array($myGrade, $grades, true) ? $myGrade : null;
        }
        $grade = $filters['grade'] ?? $myGrade;
        $grade = in_array($grade, $grades, true) ? $grade : null;

        $courses = CourseCards::withCardData(Course::query()->listed())
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(fn ($w) => $w
                ->where('title', 'ilike', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('subtitle', 'ilike', '%'.addcslashes($term, '%_\\').'%')))
            ->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
            ->when($filters['subject'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('subject', fn ($s) => $s->where('slug', $slug)))
            ->when(($filters['sort'] ?? null) === 'price_asc', fn (Builder $q) => $q->orderBy('price_minor'))
            ->when(($filters['sort'] ?? null) === 'price_desc', fn (Builder $q) => $q->orderByDesc('price_minor'))
            ->when(($filters['sort'] ?? null) === 'title', fn (Builder $q) => $q->orderBy('title'))
            ->when(($filters['price'] ?? null) === 'free', fn (Builder $q) => $q->where('price_minor', 0))
            ->when(($filters['price'] ?? null) === 'paid', fn (Builder $q) => $q->where('price_minor', '>', 0))
            ->when($filters['level'] ?? null, fn (Builder $q, string $level) => $q->where('level', $level))
            ->when($grade, fn (Builder $q, string $g) => $q->where(fn ($w) => $w->where('grade', $g)->orWhereNull('grade')))
            ->orderByDesc('published_at')
            ->limit(200)
            ->get();

        return Inertia::render('site/courses', [
            'courses' => CourseCards::cards($courses),
            'bundles' => Bundle::query()->published()->withCount('courses')->orderByDesc('published_at')->limit(50)->get()
                ->map(fn (Bundle $b) => [
                    ...$b->only(['slug', 'title', 'price_minor', 'currency']),
                    'is_free' => $b->isFree(),
                    'courses_count' => (int) $b->getAttribute('courses_count'),
                ])->values(),
            'categories' => CourseCategory::query()->whereHas('courses', fn ($q) => $q->listed())->withCount(['courses' => fn ($q) => $q->listed()])->orderBy('sort_order')->get(['id', 'name', 'slug'])
                ->map(fn (CourseCategory $c) => ['name' => $c->name, 'slug' => $c->slug, 'courses_count' => (int) $c->getAttribute('courses_count')])->values(),
            'levels' => Course::LEVELS,
            'subjects' => Subject::query()->whereHas('courses', fn ($q) => $q->listed())->orderBy('sort_order')->get(['name', 'slug']),
            'filters' => (object) array_filter($filters),
            'grades' => $grades,
            'grade' => $grade,
            'myGrade' => $myGrade,
            'placement' => $this->placementTest(),
        ]);
    }

    /** A student sets their own school grade from the catalogue. */
    /**
     * The academy's open placement test, offered above the catalogue.
     *
     * @return array{title: string, url: string}|null
     */
    private function placementTest(): ?array
    {
        $test = Assessment::query()->where('type', 'placement')->where('status', 'published')->whereNotNull('public_code')->latest()->get()
            ->first(fn (Assessment $a) => $a->isOpen());

        return $test === null ? null : ['title' => $test->title, 'url' => route('placement.show', $test->public_code)];
    }

    /**
     * The course's visible reviews (newest 20), and the student's own.
     *
     * @return array<string, mixed>|null
     */
    private function reviews(Course $course, ?Membership $me, bool $enrolled): ?array
    {
        if (! AcademySettings::current()->reviews_enabled) {
            return null;
        }

        $mine = $me === null ? null : CourseReview::query()->where('course_id', $course->id)->where('student_membership_id', $me->id)->first();

        return [
            'items' => CourseReview::query()->visible()->where('course_id', $course->id)->latest()->limit(20)->with('student.user:id,name')->get()
                ->map(fn (CourseReview $r) => [
                    'id' => $r->id,
                    'rating' => $r->rating,
                    'body' => $r->body,
                    'name' => $r->student->user->name,
                    'created_at' => $r->created_at->toIso8601String(),
                ])->values(),
            'breakdown' => collect(range(5, 1))->mapWithKeys(fn (int $n) => [$n => 0])
                ->replace(CourseReview::query()->visible()->where('course_id', $course->id)->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating')->map(fn ($n) => (int) $n))
                ->all(),
            'canReview' => $enrolled,
            'mine' => $mine === null ? null : [
                'rating' => $mine->rating,
                'body' => $mine->body,
                'hidden' => $mine->hidden_at !== null,
            ],
        ];
    }

    public function saveGrade(Request $request): RedirectResponse
    {
        $data = $request->validate(['grade' => ['required', 'string', Rule::in(AcademySettings::grades())]]);
        $me = $this->access->membership($request->user()->id) ?? abort(403);

        StudentProfile::query()->updateOrCreate(['membership_id' => $me->id], ['grade' => $data['grade']]);

        return redirect()->route('site.courses')->with('status', 'grade-saved');
    }

    public function show(Request $request, string $slug, Progression $progression, EnrollmentService $enrollments): Response
    {
        $course = Course::query()->where('slug', $slug)->firstOrFail();
        $me = $this->access->membership($request->user()?->id);
        $staff = $this->access->canEdit($me, $course);
        if (! $staff && $course->isOpenToVisitors()) {
            app(PageViews::class)->record($request, 'course', $course->id);
        }
        $enrollment = $this->access->enrollmentOf($me, $course);

        // Drafts and private courses exist only for their staff and students.
        abort_unless($course->isOpenToVisitors() || $staff || $enrollment !== null, 404);

        $course->load(['category:id,name,slug', 'subject:id,name,slug']);
        $course->loadCount(['lessons' => fn ($q) => $q->where('status', 'published')]);
        $course->loadSum(['lessons as duration_seconds_sum' => fn ($q) => $q->where('status', 'published')], 'duration_seconds');

        return Inertia::render('site/course', [
            'course' => [
                ...CourseCards::card($course),
                'description' => $course->description,
                'outcomes' => $course->outcomes ?? [],
                'requirements' => $course->requirements ?? [],
                'audience' => $course->audience ?? [],
                'promo_video' => VideoEmbed::from($course->promo_video_url),
                'certificate_enabled' => (bool) $course->certificate_enabled,
                'subject' => $course->subject?->only(['name', 'slug']),
                'updated_at' => $course->updated_at?->toIso8601String(),
                'language' => $course->language,
                'sequential' => $course->sequential,
                'access_days' => $course->access_days,
                'status' => $course->status,
            ],
            'instructors' => CourseInstructor::query()
                ->where('course_id', $course->id)
                ->where('role', 'lead')
                ->with('membership.user:id,name')
                ->get()
                ->map(fn (CourseInstructor $i) => $i->membership->user->name),
            // Teacher profiles the academy made public.
            'teachers' => TeacherProfile::query()
                ->where('is_public', true)
                ->whereIn('membership_id', CourseInstructor::query()->where('course_id', $course->id)->select('membership_id'))
                ->with('membership.user:id,name')
                ->orderBy('sort_order')
                ->get()
                ->map(fn (TeacherProfile $p) => TeacherSiteController::card($p))
                ->values(),
            'bundles' => Bundle::query()->published()
                ->whereIn('id', BundleItem::query()->where('course_id', $course->id)->select('bundle_id'))
                ->get(['title', 'slug', 'price_minor', 'currency'])
                ->map->only(['title', 'slug', 'price_minor', 'currency'])
                ->values(),
            'outline' => $progression->outline($course, $enrollment, $staff),
            'enrollment' => $enrollment === null ? null : [
                'status' => $enrollment->status,
                'has_access' => $enrollment->grantsAccess(),
                'progress_percent' => $enrollment->progress_percent,
                'expires_at' => $enrollment->expires_at?->toIso8601String(),
                'last_lesson_id' => $enrollment->last_lesson_id,
            ],
            'missingPrerequisites' => $me === null ? [] : $enrollments->missingPrerequisites($course, $me),
            'prerequisites' => $course->prerequisites()->orderBy('title')->get(['courses.title', 'courses.slug'])->map->only(['title', 'slug']),
            'isStaff' => $staff,
            'reviews' => $this->reviews($course, $me, $enrollment !== null),
            // Other courses in the same category, newest first.
            'related' => $course->category_id === null ? [] : CourseCards::cards(
                CourseCards::withCardData(Course::query()->listed())
                    ->where('category_id', $course->category_id)
                    ->whereKeyNot($course->id)
                    ->orderByDesc('published_at')
                    ->limit(4)
                    ->get()
            ),
            'paymentOptions' => $course->isFree() ? [] : app(CheckoutService::class)->accountsFor($course->currency)->pluck('provider')->values(),
            // A parent can buy for a linked child.
            'buyFor' => $course->isFree() ? [] : app(Guardians::class)->childrenForBuying($request->user()?->id),
        ]);
    }

    /**
     * Enrolls the signed-in person in a free course. Someone with an M3een
     * account who is not yet in the academy joins it as a student first.
     */
    public function enroll(Request $request, string $slug, EnrollmentService $enrollments, MembershipService $memberships): RedirectResponse
    {
        $course = Course::query()->where('slug', $slug)->firstOrFail();
        abort_unless($course->isOpenToVisitors(), 404);

        $enrollment = DB::transaction(function () use ($request, $course, $enrollments, $memberships) {
            $me = $this->access->membership($request->user()->id) ?? $memberships->joinAsStudent($request->user());
            abort_unless($me->isActive(), 403);

            return $enrollments->selfEnroll($course, $me);
        });

        $first = app(Progression::class)->outline($course, $enrollment)[0]['lessons'][0]['id'] ?? null;

        return ($first === null
            ? redirect()->route('site.courses.show', $course->slug)
            : redirect()->route('learn.lesson', ['course' => $course->slug, 'lesson' => $first]))
            ->with('status', 'enrolled');
    }

    /** A course's cover image, for anyone who may see the course. */
    public function cover(Request $request, string $course): StreamedResponse
    {
        $record = Course::query()->whereKey($course)->firstOrFail();
        $me = $this->access->membership($request->user()?->id);
        abort_unless($record->isOpenToVisitors() || $this->access->canEdit($me, $record) || $this->access->enrollmentOf($me, $record) !== null, 404);

        $file = $record->cover ?? abort(404);
        $disk = Storage::disk($file->disk);
        abort_unless($disk->exists($file->storage_key), 404);

        return $disk->response($file->storage_key, null, [
            'Content-Type' => $file->mime,
            'Cache-Control' => $record->isOpenToVisitors() ? 'public, max-age=3600' : 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
