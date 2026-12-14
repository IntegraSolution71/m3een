<?php

namespace App\Modules\Support\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Support\Models\SupportAccessGrant;
use App\Modules\Support\Models\SupportTicket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Safe support access for the academy in scope.
 *
 * M3een staff never see an academy's data by default. A staff member asks
 * (with a reason and a number of hours), and someone in the academy with
 * support_access.approve says yes or no. The academy can also offer access
 * itself. Access ends by itself when the hours run out, and the academy can
 * revoke it at any moment. Every step, and every page support opens while
 * access is in force, is written to the academy's own audit log.
 */
class SupportAccess
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly PlatformSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function maxHours(): int
    {
        return max(1, min(168, (int) $this->settings->get('support_access_max_hours')));
    }

    /** The grant in force now, if any. */
    public function inForce(): ?SupportAccessGrant
    {
        return SupportAccessGrant::query()->inForce()->orderByDesc('expires_at')->first();
    }

    public function pending(): ?SupportAccessGrant
    {
        return SupportAccessGrant::query()->where('status', SupportAccessGrant::REQUESTED)->latest()->first();
    }

    public function request(User $staff, string $reason, int $hours, ?SupportTicket $ticket = null): SupportAccessGrant
    {
        $this->checkHours($hours);

        if ($this->pending() !== null) {
            throw ValidationException::withMessages(['reason' => __('This academy already has a request waiting for an answer.')]);
        }

        $grant = SupportAccessGrant::query()->create([
            'requested_by' => $staff->id,
            'reason' => $reason,
            'ticket_id' => $ticket?->id,
            'hours' => $hours,
            'status' => SupportAccessGrant::REQUESTED,
        ]);

        $this->notifier->send($this->approverIds(), 'support_access_requested', ['hours' => $hours, 'reason' => $reason], '/manage/support-access');

        return $grant;
    }

    /** The academy offers access without being asked. */
    public function offer(Membership $approver, int $hours, string $reason, ?SupportTicket $ticket = null): SupportAccessGrant
    {
        $this->checkHours($hours);

        return SupportAccessGrant::query()->create([
            'reason' => $reason,
            'ticket_id' => $ticket?->id,
            'hours' => $hours,
            'status' => SupportAccessGrant::ACTIVE,
            'decided_by' => $approver->id,
            'decided_at' => now(),
            'expires_at' => now()->addHours($hours),
        ]);
    }

    /** Approves a request, for the hours asked or fewer. */
    public function approve(SupportAccessGrant $grant, Membership $approver, ?int $hours = null): void
    {
        $this->ensureStatus($grant, SupportAccessGrant::REQUESTED);
        $hours = min($hours ?? $grant->hours, $grant->hours);
        $this->checkHours($hours);

        $grant->update([
            'status' => SupportAccessGrant::ACTIVE,
            'hours' => $hours,
            'decided_by' => $approver->id,
            'decided_at' => now(),
            'expires_at' => now()->addHours($hours),
        ]);
    }

    public function decline(SupportAccessGrant $grant, Membership $approver): void
    {
        $this->ensureStatus($grant, SupportAccessGrant::REQUESTED);
        $grant->update(['status' => SupportAccessGrant::DECLINED, 'decided_by' => $approver->id, 'decided_at' => now()]);
    }

    /** Ends access now. Works on an active grant, even an expired one. */
    public function revoke(SupportAccessGrant $grant, User $by): void
    {
        $this->ensureStatus($grant, SupportAccessGrant::ACTIVE);
        $grant->update(['status' => SupportAccessGrant::REVOKED, 'revoked_by' => $by->id, 'revoked_at' => now()]);
    }

    /** Staff take back a request nobody has answered yet. */
    public function withdraw(SupportAccessGrant $grant): void
    {
        $this->ensureStatus($grant, SupportAccessGrant::REQUESTED);
        $grant->update(['status' => SupportAccessGrant::WITHDRAWN]);
    }

    /** Written to the academy's log each time support opens a page of its data. */
    public function recordView(SupportAccessGrant $grant, string $section, User $staff): void
    {
        $this->audit->record('support.viewed', $grant, after: ['section' => $section, 'grant_expires_at' => $grant->expires_at?->toIso8601String()], actorUserId: $staff->id);
    }

    /** @return list<string> memberships that may approve support access */
    private function approverIds(): array
    {
        return array_values(DB::table('membership_roles as mr')
            ->join('role_permissions as rp', fn ($j) => $j->on('rp.role_id', '=', 'mr.role_id')->on('rp.tenant_id', '=', 'mr.tenant_id'))
            ->join('memberships as m', fn ($j) => $j->on('m.id', '=', 'mr.membership_id')->on('m.tenant_id', '=', 'mr.tenant_id'))
            ->where('rp.permission_key', 'support_access.approve')
            ->where('m.status', Membership::STATUS_ACTIVE)
            ->distinct()
            ->pluck('mr.membership_id')
            ->all());
    }

    private function checkHours(int $hours): void
    {
        if ($hours < 1 || $hours > $this->maxHours()) {
            throw ValidationException::withMessages(['hours' => __('Choose between 1 and :max hours.', ['max' => $this->maxHours()])]);
        }
    }

    private function ensureStatus(SupportAccessGrant $grant, string $status): void
    {
        if ($grant->status !== $status) {
            throw ValidationException::withMessages(['grant' => __('This request has already been answered.')]);
        }
    }
}
