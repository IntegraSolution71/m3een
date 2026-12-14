<?php

namespace App\Modules\People\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Learning\Services\CourseCards;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The academy site's teachers page, and teacher photos. Only profiles
 * the academy made public are shown to visitors.
 */
class TeacherSiteController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(): Response
    {
        $profiles = TeacherProfile::query()
            ->where('is_public', true)
            ->with('membership.user:id,name')
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (TeacherProfile $p) => $p->membership->isActive());

        return Inertia::render('site/teachers', [
            'teachers' => $profiles->map(fn (TeacherProfile $p) => [
                ...self::card($p),
                'courses' => Course::query()
                    ->listed()
                    ->whereIn('id', CourseInstructor::query()->where('membership_id', $p->membership_id)->select('course_id'))
                    ->orderBy('title')
                    ->get(['title', 'slug'])
                    ->map->only(['title', 'slug'])
                    ->values(),
            ])->values(),
        ]);
    }

    /** One public teacher's page: profile and the courses they lead or teach. */
    public function show(string $profile): Response
    {
        $record = TeacherProfile::query()
            ->whereKey($profile)
            ->where('is_public', true)
            ->with('membership.user:id,name')
            ->firstOrFail();
        abort_unless($record->membership->isActive(), 404);

        $courses = CourseCards::withCardData(Course::query()->listed())
            ->whereIn('id', CourseInstructor::query()->where('membership_id', $record->membership_id)->select('course_id'))
            ->orderByDesc('published_at')
            ->get();

        return Inertia::render('site/teacher', [
            'teacher' => self::card($record),
            'courses' => CourseCards::cards($courses),
        ]);
    }

    public function photo(Request $request, string $profile): StreamedResponse
    {
        $record = TeacherProfile::query()->whereKey($profile)->firstOrFail();
        $me = $this->context->membershipFor($request->user()?->id);
        abort_unless($record->is_public || ($me !== null && ($me->id === $record->membership_id || $this->authorizer->allowsEverywhere($me, 'staff.manage'))), 404);

        $file = $record->photo ?? abort(404);
        $disk = Storage::disk($file->disk);
        abort_unless($disk->exists($file->storage_key), 404);

        return $disk->response($file->storage_key, null, [
            'Content-Type' => $file->mime,
            'Cache-Control' => $record->is_public ? 'public, max-age=3600' : 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /** @return array<string, mixed> */
    public static function card(TeacherProfile $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->membership->user->name,
            'headline' => $p->headline,
            'bio' => $p->bio,
            'specialties' => $p->specialties,
            'photo_url' => $p->photoUrl(),
        ];
    }
}
