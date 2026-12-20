<?php

namespace App\Modules\Courses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Certificates\Models\CertificateTemplate;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CoursePrerequisite;
use App\Modules\Courses\Models\Subject;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Files\Services\TenantFileStore;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\Progression;
use App\Modules\Organization\Models\Branch;
use App\Modules\Tenancy\TenantContext;
use App\Support\Video\VideoEmbed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Managing courses on the academy's host: list, create, details, price,
 * publishing, cover, instructors and prerequisites. Curriculum and lessons
 * have their own controllers.
 */
class CourseController extends Controller
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canCreate($me), 403);

        $courses = $this->access->scopeManageable(Course::query(), $me)
            ->withCount(['lessons', 'enrollments as students_count' => fn ($q) => $q->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])])
            ->orderByDesc('updated_at')
            ->get();

        return Inertia::render('manage/courses/index', [
            'courses' => $courses->map(fn (Course $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'slug' => $c->slug,
                'status' => $c->status,
                'visibility' => $c->visibility,
                'price_minor' => $c->price_minor,
                'currency' => $c->currency,
                'lessons_count' => $c->lessons_count,
                'students_count' => $c->students_count,
                'cover_url' => $c->coverUrl(),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canCreate($me), 403);

        $data = $request->validate(['title' => ['required', 'string', 'max:200']]);

        $course = DB::transaction(function () use ($data, $me) {
            $course = Course::query()->create([
                'title' => $data['title'],
                'slug' => $this->uniqueSlug($data['title']),
                'language' => $this->context->require()->default_locale,
                'owner_membership_id' => $me->id,
            ]);

            CourseInstructor::query()->create(['course_id' => $course->id, 'membership_id' => $me->id, 'role' => 'lead']);
            $course->sections()->create(['title' => __('Section 1'), 'position' => 1]);

            return $course;
        });

        return redirect()->route('manage.courses.edit', $course)->with('status', 'course-created');
    }

    public function edit(Request $request, Course $course, Progression $progression): Response
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canEdit($me, $course), 403);

        return Inertia::render('manage/courses/edit', [
            'course' => [
                ...$course->only([
                    'id', 'slug', 'title', 'subtitle', 'description', 'category_id', 'subject_id', 'branch_id',
                    'level', 'language', 'status', 'visibility', 'price_minor', 'currency', 'sequential', 'access_days',
                    'certificate_enabled', 'certificate_template_id', 'compare_price_minor', 'outcomes',
                    'requirements', 'audience', 'grade', 'promo_video_url',
                ]),
                'cover_url' => $course->coverUrl(),
                'public_url' => route('site.courses.show', $course->slug, false),
            ],
            'canPublish' => $this->access->canPublish($me, $course),
            'outline' => $progression->outline($course, null, staff: true),
            'categories' => CourseCategory::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'subjects' => Subject::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'branches' => $this->context->require()->type === 'institution'
                ? Branch::query()->orderBy('created_at')->get(['id', 'name'])
                : [],
            'instructors' => $course->instructors()->with('membership.user:id,name,email')->get()->map(fn (CourseInstructor $i) => [
                'id' => $i->id,
                'role' => $i->role,
                'name' => $i->membership->user->name,
                'email' => $i->membership->user->email,
            ]),
            'prerequisites' => CoursePrerequisite::query()->where('course_id', $course->id)->pluck('required_course_id'),
            'otherCourses' => Course::query()->whereKeyNot($course->id)->orderBy('title')->get(['id', 'title']),
            'certificateTemplates' => CertificateTemplate::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default']),
            'levels' => Course::LEVELS,
            'grades' => AcademySettings::grades(),
            'visibilities' => Course::VISIBILITIES,
            'limits' => ['coverKb' => config('m3een.courses.cover_max_kb')],
        ]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canEdit($me, $course), 403);
        $canPublish = $this->access->canPublish($me, $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[^\s\/?#]+$/u', Rule::unique('courses', 'slug')->where('tenant_id', $course->tenant_id)->ignore($course->id)],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:20000'],
            'category_id' => ['nullable', 'uuid', Rule::exists('course_categories', 'id')->where('tenant_id', $course->tenant_id)],
            'subject_id' => ['nullable', 'uuid', Rule::exists('subjects', 'id')->where('tenant_id', $course->tenant_id)],
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('tenant_id', $course->tenant_id)],
            'level' => ['required', Rule::in(Course::LEVELS)],
            // One of the academy's school grades, or none (every grade).
            'grade' => ['nullable', 'string', Rule::in(AcademySettings::grades())],
            'language' => ['required', Rule::in(config('m3een.locales'))],
            'sequential' => ['boolean'],
            'access_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'certificate_enabled' => ['boolean'],
            'certificate_template_id' => ['nullable', 'uuid', Rule::exists('certificate_templates', 'id')->where('tenant_id', $course->tenant_id)],
            'prerequisites' => ['array', 'max:10'],
            'prerequisites.*' => ['uuid', 'distinct', Rule::notIn([$course->id]), Rule::exists('courses', 'id')->where('tenant_id', $course->tenant_id)],
            // Price, status and visibility need courses.publish.
            'price' => [Rule::requiredIf($canPublish), 'numeric', 'min:0', 'max:10000000'],
            'currency' => [Rule::requiredIf($canPublish), Rule::in(['EGP', 'SAR', 'AED', 'KWD', 'QAR', 'BHD', 'OMR', 'JOD', 'USD', 'EUR'])],
            'visibility' => [Rule::requiredIf($canPublish), Rule::in(Course::VISIBILITIES)],
            // The earlier price shown struck through; only above the price.
            'compare_price' => ['nullable', 'numeric', 'min:0', 'max:10000000', 'gt:price'],
            // Course page lists: what students will learn, what they need, who it is for.
            'outcomes' => ['array', 'max:12'],
            'outcomes.*' => ['nullable', 'string', 'max:200'],
            'requirements' => ['array', 'max:12'],
            'requirements.*' => ['nullable', 'string', 'max:200'],
            'audience' => ['array', 'max:12'],
            'audience.*' => ['nullable', 'string', 'max:200'],
            // A YouTube or Vimeo address, shown as a player on the course page.
            'promo_video_url' => ['nullable', 'string', 'max:300', function (string $attribute, mixed $value, \Closure $fail) {
                if (VideoEmbed::from(is_string($value) ? $value : null) === null) {
                    $fail(__('Paste a YouTube or Vimeo video address.'));
                }
            }],
        ]);

        DB::transaction(function () use ($course, $data, $canPublish) {
            $course->fill(Arr::only($data, [
                'title', 'slug', 'subtitle', 'description', 'category_id', 'subject_id', 'branch_id',
                'level', 'language', 'access_days', 'promo_video_url',
            ]));
            if (array_key_exists('grade', $data)) {
                $course->grade = $data['grade'];
            }
            $course->sequential = (bool) ($data['sequential'] ?? false);
            $course->certificate_enabled = (bool) ($data['certificate_enabled'] ?? false);
            $course->certificate_template_id = $data['certificate_template_id'] ?? null;
            foreach (['outcomes', 'requirements', 'audience'] as $list) {
                if (array_key_exists($list, $data)) {
                    $course->{$list} = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $data[$list]), fn (string $v) => $v !== ''));
                }
            }

            if ($canPublish) {
                $course->price_minor = (int) round(((float) $data['price']) * 100);
                $course->currency = $data['currency'];
                $course->visibility = $data['visibility'];
                $course->compare_price_minor = isset($data['compare_price']) && (float) $data['compare_price'] > 0
                    ? (int) round(((float) $data['compare_price']) * 100)
                    : null;
            }

            $course->save();

            $wanted = array_map(fn ($id): string => (string) $id, (array) ($data['prerequisites'] ?? []));
            CoursePrerequisite::query()->where('course_id', $course->id)->whereNotIn('required_course_id', $wanted)->get()->each->delete();
            foreach ($wanted as $required) {
                CoursePrerequisite::query()->firstOrCreate(['course_id' => $course->id, 'required_course_id' => $required]);
            }
        });

        return back()->with('status', 'course-saved');
    }

    /** Publish, unpublish (back to draft) or archive. */
    public function status(Request $request, Course $course): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canPublish($me, $course), 403);

        $data = $request->validate(['status' => ['required', Rule::in(Course::STATUSES)]]);

        if ($data['status'] === 'published' && ! $course->lessons()->where('status', 'published')->exists()) {
            return back()->withErrors(['status' => __('Publish at least one lesson before publishing the course.')]);
        }

        if ($data['status'] === 'published' && $course->status !== 'published') {
            app(Entitlements::class)->ensureRoom('max_published_courses');
        }

        $course->status = $data['status'];
        $course->published_at = $data['status'] === 'published' ? ($course->published_at ?? now()) : $course->published_at;
        $course->save();

        return back()->with('status', 'course-'.$data['status']);
    }

    /**
     * Deletes a course nobody is enrolled in; a course with students can
     * only be archived, so their history stays.
     */
    public function destroy(Request $request, Course $course): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canPublish($me, $course), 403);

        if ($course->enrollments()->exists()) {
            return back()->withErrors(['course' => __('This course has students. Archive it instead.')]);
        }

        $course->delete();

        return redirect()->route('manage.courses.index')->with('status', 'course-deleted');
    }

    public function uploadCover(Request $request, Course $course, TenantFileStore $files): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canEdit($me, $course), 403);

        $upload = $request->validate([
            'file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.config('m3een.courses.cover_max_kb'), 'dimensions:min_width=200,min_height=100,max_width=6000,max_height=6000'],
        ])['file'];

        DB::transaction(function () use ($course, $upload, $files, $request) {
            $previous = $course->cover;
            $file = $files->store($upload, 'course_cover', $request->user()->id);
            $course->forceFill(['cover_file_id' => $file->id])->save();
            $files->delete($previous);
        });

        return back()->with('status', 'cover-uploaded');
    }

    public function removeCover(Request $request, Course $course, TenantFileStore $files): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canEdit($me, $course), 403);

        DB::transaction(function () use ($course, $files) {
            $previous = $course->cover;
            $course->forceFill(['cover_file_id' => null])->save();
            $files->delete($previous);
        });

        return back()->with('status', 'cover-removed');
    }

    /** Adds a staff member of the academy as lead teacher or assistant. */
    public function addInstructor(Request $request, Course $course): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canPublish($me, $course), 403);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', Rule::in(CourseInstructor::ROLES)],
        ]);

        $membership = Membership::query()
            ->whereHas('user', fn ($q) => $q->where('email', Str::lower($data['email'])))
            ->where('status', Membership::STATUS_ACTIVE)
            ->first();

        if ($membership === null || ! array_intersect($membership->roleKeys(), ['owner', 'academy_admin', 'branch_manager', 'teacher', 'teaching_assistant'])) {
            return back()->withErrors(['email' => __('No teacher or assistant in this academy has this email.')]);
        }

        CourseInstructor::query()->updateOrCreate(
            ['course_id' => $course->id, 'membership_id' => $membership->id],
            ['role' => $data['role']],
        );

        return back()->with('status', 'instructor-added');
    }

    public function removeInstructor(Request $request, Course $course, CourseInstructor $instructor): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canPublish($me, $course), 403);
        abort_unless($instructor->course_id === $course->id, 404);

        $instructor->delete();

        return back()->with('status', 'instructor-removed');
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(trim((string) preg_replace('/[\s\/?#]+/u', '-', mb_strtolower($title)), '-'), 100, '') ?: 'course';
        $slug = $base;

        for ($i = 2; Course::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
