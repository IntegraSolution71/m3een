<?php

namespace App\Modules\Courses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\BundleItem;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\BundleEnrollment;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Course bundles (packages). A bundle spans courses and sets a price, so
 * managing bundles needs courses.publish across the academy; enrolling
 * students in one needs students.manage across the academy.
 */
class BundleController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeManage($request);

        return Inertia::render('manage/bundles/index', [
            'bundles' => Bundle::query()
                ->withCount('courses')
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (Bundle $b) => [
                    ...$b->only(['id', 'slug', 'title', 'status', 'price_minor', 'currency']),
                    'courses_count' => (int) $b->getAttribute('courses_count'),
                    'students_count' => Enrollment::query()->where('bundle_id', $b->id)->distinct()->count('student_membership_id'),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate(['title' => ['required', 'string', 'max:200']]);

        $slug = Str::slug($data['title']) ?: 'bundle';
        $base = Str::limit($slug, 100, '');
        $i = 1;
        while (Bundle::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        $bundle = Bundle::query()->create(['title' => $data['title'], 'slug' => $slug]);

        return redirect()->route('manage.bundles.edit', $bundle->id)->with('status', 'bundle-created');
    }

    public function edit(Request $request, Bundle $bundle): Response
    {
        $me = $this->authorizeManage($request);

        $enrollments = Enrollment::query()
            ->where('bundle_id', $bundle->id)
            ->with('student.user:id,name,email')
            ->get()
            ->groupBy('student_membership_id');

        return Inertia::render('manage/bundles/edit', [
            'bundle' => [
                ...$bundle->only(['id', 'slug', 'title', 'description', 'status', 'price_minor', 'currency', 'access_days', 'renews']),
                'public_url' => route('site.bundles.show', $bundle->slug, false),
            ],
            'courseIds' => $bundle->courses()->pluck('courses.id'),
            'courses' => Course::query()->orderBy('title')->get(['id', 'title', 'status', 'price_minor', 'currency']),
            'canEnroll' => $this->authorizer->allowsEverywhere($me, 'students.manage'),
            'students' => $enrollments->map(function ($rows) {
                /** @var Enrollment $first */
                $first = $rows->first();

                return [
                    'id' => $first->student_membership_id,
                    'name' => $first->student->user->name,
                    'email' => $first->student->user->email,
                    'active' => $rows->contains(fn (Enrollment $e) => $e->grantsAccess()),
                    'courses' => $rows->count(),
                    'until' => $rows->max('expires_at')?->toIso8601String(),
                ];
            })->values(),
        ]);
    }

    public function update(Request $request, Bundle $bundle): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[^\s\/?#]+$/u', Rule::unique('bundles', 'slug')->where('tenant_id', $bundle->tenant_id)->ignore($bundle->id)],
            'description' => ['nullable', 'string', 'max:20000'],
            'price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'currency' => ['required', Rule::in(['EGP', 'SAR', 'AED', 'KWD', 'QAR', 'BHD', 'OMR', 'JOD', 'USD', 'EUR'])],
            'access_days' => ['nullable', 'required_if_accepted:renews', 'integer', 'min:1', 'max:3650'],
            'renews' => ['boolean'],
            'course_ids' => ['array', 'max:50'],
            'course_ids.*' => ['uuid', 'distinct', Rule::exists('courses', 'id')->where('tenant_id', $bundle->tenant_id)->whereNull('deleted_at')],
        ]);

        if (($data['renews'] ?? false) && (float) $data['price'] <= 0) {
            throw ValidationException::withMessages(['renews' => __('A monthly membership needs a price.')]);
        }

        DB::transaction(function () use ($bundle, $data) {
            $bundle->fill(Arr::only($data, ['title', 'slug', 'description', 'currency', 'access_days']));
            $bundle->renews = (bool) ($data['renews'] ?? false);
            $bundle->price_minor = (int) round(((float) $data['price']) * 100);
            $bundle->save();

            $wanted = array_values(array_map(fn ($id): string => (string) $id, (array) ($data['course_ids'] ?? [])));
            BundleItem::query()->where('bundle_id', $bundle->id)->whereNotIn('course_id', $wanted)->get()->each->delete();
            foreach ($wanted as $position => $courseId) {
                BundleItem::query()->updateOrCreate(['bundle_id' => $bundle->id, 'course_id' => $courseId], ['position' => $position]);
            }
        });

        return back()->with('status', 'bundle-saved');
    }

    public function status(Request $request, Bundle $bundle): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate(['status' => ['required', Rule::in(Bundle::STATUSES)]]);

        if ($data['status'] === 'published' && ! $bundle->courses()->exists()) {
            return back()->withErrors(['status' => __('Add at least one course before publishing the bundle.')]);
        }

        $bundle->status = $data['status'];
        $bundle->published_at ??= $data['status'] === 'published' ? now() : null;
        $bundle->save();

        return back()->with('status', 'bundle-saved');
    }

    public function destroy(Request $request, Bundle $bundle): RedirectResponse
    {
        $this->authorizeManage($request);
        $bundle->delete();

        return redirect()->route('manage.bundles.index')->with('status', 'bundle-deleted');
    }

    public function enroll(Request $request, Bundle $bundle, BundleEnrollment $bundles, MembershipService $memberships): RedirectResponse
    {
        $me = $this->authorizeManage($request);
        abort_unless($this->authorizer->allowsEverywhere($me, 'students.manage'), 403);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $user = User::query()->where('email', Str::lower($data['email']))->first();
        if ($user === null) {
            return back()->withErrors(['email' => __('No M3een account uses this email. Ask the student to sign up on the academy site first.')]);
        }

        DB::transaction(function () use ($user, $bundle, $me, $bundles, $memberships) {
            $student = Membership::query()->where('user_id', $user->id)->first() ?? $memberships->joinAsStudent($user);
            abort_if($student->status === Membership::STATUS_SUSPENDED, 422, __('This member is suspended.'));
            $bundles->enroll($bundle, $student, 'manual', $me);
        });

        return back()->with('status', 'student-enrolled');
    }

    public function revoke(Request $request, Bundle $bundle, Membership $student, BundleEnrollment $bundles): RedirectResponse
    {
        $me = $this->authorizeManage($request);
        abort_unless($this->authorizer->allowsEverywhere($me, 'students.manage'), 403);

        $bundles->revoke($bundle, $student);

        return back()->with('status', 'enrollment-revoked');
    }

    private function authorizeManage(Request $request): Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($me !== null && $this->authorizer->allowsEverywhere($me, 'courses.publish'), 403);

        return $me;
    }
}
