<?php

namespace App\Modules\Learning\Services;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Models\Page;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Services\LiveAccess;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Models\GatewayAccount;

/**
 * What the academy dashboard shows one member: their own learning (courses
 * in progress, upcoming live sessions, latest notifications, certificates)
 * and, for academy-wide staff, an overview and a setup checklist. Every
 * query runs inside the academy's scope (global scope plus RLS), and the
 * learning part is further limited to the member's own rows.
 */
class AcademyDashboard
{
    public function __construct(
        private readonly LiveAccess $live,
        private readonly Authorizer $authorizer,
    ) {}

    /** @return array<string, mixed> */
    public function for(?Membership $me, string $locale): array
    {
        if ($me === null) {
            return ['learning' => [], 'live' => [], 'notifications' => [], 'certificatesCount' => 0, 'overview' => null, 'setup' => null];
        }

        return [
            'learning' => $this->learning($me),
            'live' => $this->upcomingLive($me),
            'notifications' => $this->notifications($me),
            'certificatesCount' => Certificate::query()
                ->where('student_membership_id', $me->id)
                ->whereNull('revoked_at')
                ->count(),
            // Academy-wide numbers only for staff whose grant covers the whole
            // academy, so a branch-scoped manager never sees other branches.
            'overview' => $this->authorizer->allowsEverywhere($me, 'settings.manage')
                || $this->authorizer->allowsEverywhere($me, 'reports.view')
                ? $this->overview() : null,
            'setup' => $this->authorizer->allowsEverywhere($me, 'settings.manage') ? $this->setup($locale) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function learning(Membership $me): array
    {
        $enrollments = Enrollment::query()
            ->where('student_membership_id', $me->id)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])
            ->orderByRaw('last_activity_at desc nulls last')
            ->orderByDesc('created_at')
            ->limit(4)
            ->get();

        $courses = CourseCards::withCardData(Course::query())
            ->whereIn('id', $enrollments->pluck('course_id'))
            ->get();
        $cards = collect(CourseCards::cards($courses))->keyBy('id');

        return array_values($enrollments
            ->filter(fn (Enrollment $e) => $cards->has($e->course_id))
            ->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'status' => $e->status,
                'progress_percent' => $e->progress_percent,
                'last_lesson_id' => $e->last_lesson_id,
                'course' => $cards->get($e->course_id),
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function upcomingLive(Membership $me): array
    {
        return array_values($this->live->scopeInvited(LiveSession::query(), $me)
            ->with(['course:id,title'])
            ->whereIn('status', ['scheduled', 'live'])
            ->orderBy('starts_at')
            ->limit(3)
            ->get()
            ->filter(fn (LiveSession $s) => $s->endsAt()->isFuture())
            ->map(fn (LiveSession $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'course' => $s->course?->title,
                'starts_at' => $s->starts_at->toIso8601String(),
                'duration_minutes' => $s->duration_minutes,
                'status' => $s->status,
                'joinable' => $s->isJoinable(),
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function notifications(Membership $me): array
    {
        return array_values(Notification::query()
            ->where('membership_id', $me->id)
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Notification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'data' => $n->data,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at->toIso8601String(),
            ])->all());
    }

    /** @return array<string, int> */
    private function overview(): array
    {
        $live = [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED];

        return [
            'courses' => Course::query()->where('status', 'published')->count(),
            'drafts' => Course::query()->where('status', 'draft')->count(),
            'students' => Enrollment::query()->whereIn('status', $live)->distinct()->count('student_membership_id'),
            'newEnrollments' => Enrollment::query()->whereIn('status', $live)->where('created_at', '>=', now()->subDays(30))->count(),
            'upcomingLive' => LiveSession::query()->whereIn('status', ['scheduled', 'live'])->where('starts_at', '>=', now()->subHours(3))->count(),
        ];
    }

    /** @return list<array{key: string, done: bool}> */
    private function setup(string $locale): array
    {
        $settings = AcademySettings::query()->first();
        $home = Page::findPublished('home', $locale);
        $homeTypes = collect($home === null ? [] : $home->blocks)->pluck('type');

        return [
            ['key' => 'logo', 'done' => $settings?->logo_file_id !== null],
            ['key' => 'homepage', 'done' => $homeTypes->intersect(['courses', 'categories', 'teachers'])->isNotEmpty()],
            ['key' => 'course', 'done' => Course::query()->where('status', 'published')->exists()],
            ['key' => 'payments', 'done' => GatewayAccount::query()->where('status', 'active')->where('is_enabled', true)->exists()],
        ];
    }
}
