<?php

namespace App\Modules\People\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Files\Services\TenantFileStore;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teacher profiles. Staff with staff.manage see every teacher and edit
 * any profile; every teacher edits their own (they need courses.edit).
 */
class TeacherController extends Controller
{
    /** Roles whose holders teach and so may have a teacher profile. */
    public const array TEACHING_ROLES = ['owner', 'academy_admin', 'branch_manager', 'teacher', 'teaching_assistant'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        abort_unless($this->authorizer->allowsEverywhere($me, 'staff.manage'), 403);

        $teachers = Membership::query()
            ->whereHas('roleAssignments.role', fn ($q) => $q->whereIn('key', self::TEACHING_ROLES))
            ->with('user:id,name,email')
            ->get();
        $profiles = TeacherProfile::query()->whereIn('membership_id', $teachers->pluck('id'))->get()->keyBy('membership_id');

        return Inertia::render('manage/teachers/index', [
            'teachers' => $teachers->map(fn (Membership $m) => [
                'id' => $m->id,
                'name' => $m->user->name,
                'email' => $m->user->email,
                'roles' => $m->roleKeys(),
                'headline' => $profiles->get($m->id)?->headline,
                'is_public' => (bool) $profiles->get($m->id)?->is_public,
                'photo_url' => $profiles->get($m->id)?->photoUrl(),
                'courses_count' => CourseInstructor::query()->where('membership_id', $m->id)->count(),
            ])->sortBy('name')->values(),
        ]);
    }

    public function edit(Request $request, ?Membership $teacher = null): Response
    {
        $teacher = $this->target($request, $teacher);
        $teacher->load('user:id,name,email');
        $profile = TeacherProfile::query()->where('membership_id', $teacher->id)->first();

        return Inertia::render('manage/teachers/edit', [
            'teacher' => ['id' => $teacher->id, 'name' => $teacher->user->name, 'email' => $teacher->user->email],
            'isSelf' => $teacher->user_id === $request->user()->id,
            'profile' => [
                'headline' => $profile?->headline,
                'bio' => $profile?->bio,
                'specialties' => $profile?->specialties,
                'is_public' => (bool) $profile?->is_public,
                'sort_order' => $profile->sort_order ?? 0,
                'photo_url' => $profile?->photoUrl(),
            ],
            'limits' => ['photoKb' => config('m3een.courses.cover_max_kb')],
        ]);
    }

    public function update(Request $request, ?Membership $teacher = null): RedirectResponse
    {
        $teacher = $this->target($request, $teacher);

        $data = $request->validate([
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'specialties' => ['nullable', 'string', 'max:300'],
            'is_public' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        TeacherProfile::query()->updateOrCreate(['membership_id' => $teacher->id], [
            ...$data,
            'is_public' => (bool) ($data['is_public'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return back()->with('status', 'profile-saved');
    }

    public function uploadPhoto(Request $request, TenantFileStore $files, ?Membership $teacher = null): RedirectResponse
    {
        $teacher = $this->target($request, $teacher);
        $request->validate([
            'photo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.config('m3een.courses.cover_max_kb'), 'dimensions:max_width=4000,max_height=4000'],
        ]);

        DB::transaction(function () use ($request, $files, $teacher) {
            $profile = TeacherProfile::query()->firstOrCreate(['membership_id' => $teacher->id]);
            $old = $profile->photo;
            $profile->update(['photo_file_id' => $files->store($request->file('photo'), 'teacher_photo', $request->user()->id)->id]);
            $files->delete($old);
        });

        return back()->with('status', 'photo-saved');
    }

    public function removePhoto(Request $request, TenantFileStore $files, ?Membership $teacher = null): RedirectResponse
    {
        $teacher = $this->target($request, $teacher);
        $profile = TeacherProfile::query()->where('membership_id', $teacher->id)->first();

        if ($profile?->photo !== null) {
            $old = $profile->photo;
            $profile->update(['photo_file_id' => null]);
            $files->delete($old);
        }

        return back()->with('status', 'photo-removed');
    }

    /**
     * The profile being edited: someone else's needs staff.manage across
     * the academy; one's own needs a teaching role.
     */
    private function target(Request $request, ?Membership $teacher): Membership
    {
        $me = $this->me($request);

        if ($teacher === null || $teacher->id === $me->id) {
            abort_unless($this->authorizer->allows($me, 'courses.edit'), 403);

            return $me;
        }

        abort_unless($this->authorizer->allowsEverywhere($me, 'staff.manage'), 403);
        abort_unless($teacher->roleAssignments()->whereHas('role', fn ($q) => $q->whereIn('key', self::TEACHING_ROLES))->exists(), 404);

        return $teacher;
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
