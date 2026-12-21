<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\UsageCounter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How much of each limit the academy in scope uses now. Everything is
 * counted from the academy's own rows (row-level security applies), except
 * streaming bandwidth and video storage, which only the video provider
 * knows and which are recorded in usage_counters.
 *
 * Sizes are in bytes; counts are counts.
 */
class UsageMeter
{
    public const array STAFF_ROLES = ['academy_admin', 'branch_manager', 'teaching_assistant', 'accountant', 'support_staff'];

    /** Roles that never take a staff seat. Every other role does, an academy's own custom roles included. */
    public const array NOT_STAFF_SEATS = ['owner', 'teacher', 'student', 'parent'];

    public const int GB = 1024 * 1024 * 1024;

    public function usage(string $key): int
    {
        return match ($key) {
            'max_active_students' => $this->activeStudents(),
            'max_published_courses' => (int) DB::table('courses')->where('status', 'published')->count(),
            'max_teachers' => $this->withRoles(['teacher']),
            'max_staff' => $this->withRoles(null, exceptRoles: self::NOT_STAFF_SEATS),
            'storage_gb' => $this->storageBytes(),
            'bandwidth_gb' => $this->counter('bandwidth_bytes', $this->month()),
            'live_sessions_per_month' => (int) DB::table('live_sessions')
                ->where('status', '<>', 'cancelled')
                ->where('starts_at', '>=', $this->month())
                ->where('starts_at', '<', $this->month()->addMonth())
                ->count(),
            'custom_domains' => (int) DB::table('tenant_domains')->where('kind', 'custom')->count(),
            'ai_credits_per_month' => (int) ceil((float) DB::table('ai_requests')
                ->where('created_at', '>=', $this->month())
                ->where('created_at', '<', $this->month()->addMonth())
                ->sum('credits')),
            default => 0,
        };
    }

    /** Students with at least one running enrollment. */
    public function activeStudents(): int
    {
        return (int) DB::table('enrollments')
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->distinct()
            ->count('student_membership_id');
    }

    /** Whether this student already counts as active (so enrolling them again adds nobody). */
    public function isActiveStudent(string $membershipId): bool
    {
        return DB::table('enrollments')
            ->where('student_membership_id', $membershipId)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }

    /**
     * People (other than the owner) who hold one of the roles.
     *
     * @param  list<string>|null  $roles  null: any role not in $exceptRoles
     * @param  list<string>  $exceptRoles
     */
    public function withRoles(?array $roles, ?string $exceptMembershipId = null, array $exceptRoles = []): int
    {
        return (int) DB::table('membership_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->join('memberships as m', 'm.id', '=', 'mr.membership_id')
            ->when($roles !== null, fn ($q) => $q->whereIn('r.key', $roles))
            ->when($exceptRoles !== [], fn ($q) => $q->whereNotIn('r.key', $exceptRoles))
            ->where('m.status', 'active')
            ->when($exceptMembershipId, fn ($q) => $q->where('m.id', '<>', $exceptMembershipId))
            ->whereNotExists(fn ($q) => $q->from('membership_roles as o')
                ->join('roles as ro', 'ro.id', '=', 'o.role_id')
                ->whereColumn('o.membership_id', 'm.id')
                ->where('ro.key', 'owner'))
            ->distinct()
            ->count('m.id');
    }

    public function storageBytes(): int
    {
        return (int) DB::table('files')->sum('size_bytes')
            + $this->counter('video_storage_bytes', $this->month());
    }

    public function counter(string $metric, CarbonImmutable $period): int
    {
        return (int) (UsageCounter::query()->where('metric', $metric)->whereDate('period', $period)->value('value') ?? 0);
    }

    /**
     * Records metered usage reported by the video provider: bandwidth is
     * added to the month, video storage replaces the month's figure.
     */
    public function record(string $metric, int $bytes, ?CarbonImmutable $at = null): void
    {
        $period = ($at ?? now())->startOfMonth()->toDateString();
        $counter = UsageCounter::query()->firstOrCreate(['metric' => $metric, 'period' => $period], ['value' => 0]);
        $counter->value = $metric === 'bandwidth_bytes' ? $counter->value + $bytes : $bytes;
        $counter->save();
    }

    private function month(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfMonth();
    }
}
