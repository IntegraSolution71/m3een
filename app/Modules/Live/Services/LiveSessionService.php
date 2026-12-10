<?php

namespace App\Modules\Live\Services;

use App\Modules\Classes\Models\ClassSession;
use App\Modules\Identity\Models\Membership;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Models\LiveSessionAttendee;
use App\Modules\Live\Zoom\ZoomClient;
use App\Modules\Live\Zoom\ZoomException;
use App\Modules\Notifications\Services\Audience;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Scheduling, changing, cancelling, starting and joining live sessions,
 * and telling the invited students.
 *
 * Zoom is called before the database is written: if Zoom refuses, nothing
 * is saved; if the save fails after Zoom created a meeting, the meeting is
 * deleted again.
 */
class LiveSessionService
{
    public function __construct(
        private readonly ZoomClient $zoom,
        private readonly Audience $audience,
        private readonly Notifier $notifier,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  array{title: string, description?: string|null, course_id?: string|null, class_group_id?: string|null, class_session_id?: string|null, starts_at: CarbonImmutable, duration_minutes: int, provider: string, join_url?: string|null, passcode?: string|null, host_membership_id?: string|null}  $data
     */
    public function schedule(Membership $me, array $data): LiveSession
    {
        $session = new LiveSession([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'course_id' => $data['course_id'] ?? null,
            'class_group_id' => $data['class_group_id'] ?? null,
            'class_session_id' => $data['class_session_id'] ?? null,
            'host_membership_id' => $data['host_membership_id'] ?? $me->id,
            'starts_at' => $data['starts_at'],
            'duration_minutes' => $data['duration_minutes'],
            'provider' => $data['provider'],
            'created_by' => $me->id,
        ]);

        if ($session->provider === 'zoom') {
            $account = $this->zoomAccount();
            $meeting = $this->zoomCall(fn () => $this->zoom->createMeeting($account, $session->title, $session->starts_at, $session->duration_minutes, $session->description));
            $session->fill([
                'provider_meeting_id' => $meeting['id'],
                'join_url' => $meeting['join_url'],
                'passcode_enc' => $meeting['password'],
            ]);
        } else {
            $session->fill(['join_url' => $data['join_url'] ?? null, 'passcode_enc' => $data['passcode'] ?? null]);
        }

        try {
            DB::transaction(function () use ($session) {
                $session->save();
                $this->linkClassSession($session);
            });
        } catch (\Throwable $e) {
            if ($session->provider === 'zoom' && $session->provider_meeting_id !== null) {
                $this->deleteMeetingQuietly($session);
            }

            throw $e;
        }

        $this->notifyInvited($session, 'live_scheduled');

        return $session;
    }

    /**
     * @param  array{title: string, description?: string|null, starts_at: CarbonImmutable, duration_minutes: int, join_url?: string|null, passcode?: string|null}  $data
     */
    public function update(LiveSession $session, array $data): LiveSession
    {
        if (! in_array($session->status, ['scheduled', 'live'], true)) {
            throw ValidationException::withMessages(['starts_at' => __('This session has ended or was cancelled.')]);
        }

        $timeChanged = ! $session->starts_at->equalTo($data['starts_at']) || $session->duration_minutes !== $data['duration_minutes'];

        $session->fill([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'starts_at' => $data['starts_at'],
            'duration_minutes' => $data['duration_minutes'],
        ]);

        if ($session->provider === 'link') {
            $session->fill(['join_url' => $data['join_url'] ?? null, 'passcode_enc' => $data['passcode'] ?? null]);
        } elseif ($session->isDirty(['title', 'starts_at', 'duration_minutes'])) {
            $account = $this->zoomAccount();
            $this->zoomCall(fn () => $this->zoom->updateMeeting($account, (string) $session->provider_meeting_id, $session->title, $session->starts_at, $session->duration_minutes));
        }

        if ($timeChanged) {
            // A new time deserves a new reminder.
            $session->reminder_sent_at = null;
        }

        $session->save();

        if ($timeChanged) {
            $this->notifyInvited($session, 'live_changed');
        }

        return $session;
    }

    public function cancel(LiveSession $session): void
    {
        if ($session->status === 'cancelled' || $session->status === 'ended') {
            return;
        }

        if ($session->provider === 'zoom' && $session->provider_meeting_id !== null) {
            $account = $this->zoomAccount();
            $this->zoomCall(fn () => $this->zoom->deleteMeeting($account, (string) $session->provider_meeting_id));
        }

        $session->forceFill(['status' => 'cancelled'])->save();
        $this->notifyInvited($session, 'live_cancelled');
    }

    /**
     * The host's way in. Zoom start links expire, so a fresh one is asked
     * for each time and never stored.
     */
    public function hostUrl(LiveSession $session): string
    {
        if ($session->status === 'cancelled' || $session->status === 'ended') {
            throw ValidationException::withMessages(['session' => __('This session has ended or was cancelled.')]);
        }

        if ($session->provider === 'zoom') {
            $account = $this->zoomAccount();

            return $this->zoomCall(fn () => $this->zoom->startUrl($account, (string) $session->provider_meeting_id));
        }

        // A link meeting has no "started" event: starting it marks it live.
        if ($session->status === 'scheduled') {
            $session->forceFill(['status' => 'live', 'started_at' => now()])->save();
        }

        return (string) $session->join_url;
    }

    /** For link meetings (and Zoom when no webhook arrives): the host ends it. */
    public function end(LiveSession $session): void
    {
        if ($session->status !== 'scheduled' && $session->status !== 'live') {
            return;
        }

        $session->forceFill(['status' => 'ended', 'ended_at' => now(), 'started_at' => $session->started_at ?? $session->starts_at])->save();
    }

    /** A student clicked "join": remember it and send them on. */
    public function recordJoin(LiveSession $session, Membership $me): string
    {
        $attendee = LiveSessionAttendee::query()->firstOrNew([
            'live_session_id' => $session->id,
            'participant_key' => $me->id,
        ]);
        $attendee->fill([
            'membership_id' => $me->id,
            'display_name' => $attendee->display_name ?? $me->user?->name,
            'clicked_join_at' => $attendee->clicked_join_at ?? now(),
        ])->save();

        return (string) $session->join_url;
    }

    /** @return list<string> students invited to the session */
    public function invited(LiveSession $session): array
    {
        return $session->class_group_id !== null
            ? $this->audience->classStudents($session->class_group_id)
            : $this->audience->courseStudents((string) $session->course_id);
    }

    public function notifyInvited(LiveSession $session, string $type): int
    {
        return $this->notifier->send($this->invited($session), $type, [
            'title' => $session->title,
            'time' => $this->localTime($session->starts_at),
        ], $type === 'live_cancelled' ? null : '/live/'.$session->id);
    }

    /** The start time as people in the academy read it. */
    public function localTime(CarbonImmutable $time): string
    {
        $zone = $this->context->tenant()->timezone ?? 'Africa/Cairo';

        return $time->setTimezone($zone)->format('Y-m-d H:i').' ('.$zone.')';
    }

    private function linkClassSession(LiveSession $session): void
    {
        if ($session->class_session_id === null) {
            return;
        }

        ClassSession::query()
            ->whereKey($session->class_session_id)
            ->where('class_group_id', $session->class_group_id)
            ->update(['live_session_id' => $session->id]);
    }

    private function zoomAccount(): IntegrationAccount
    {
        $account = IntegrationAccount::zoom();

        if ($account === null || ! $account->isActive()) {
            throw ValidationException::withMessages(['provider' => __('Connect the academy\'s Zoom account first.')]);
        }

        return $account;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function zoomCall(callable $call): mixed
    {
        try {
            return $call();
        } catch (ZoomException $e) {
            Log::warning('Zoom call failed.', ['status' => $e->status, 'message' => $e->getMessage()]);

            throw ValidationException::withMessages(['provider' => __('Zoom refused the request: :message', ['message' => $e->getMessage()])]);
        }
    }

    private function deleteMeetingQuietly(LiveSession $session): void
    {
        try {
            $account = IntegrationAccount::zoom();
            if ($account !== null) {
                $this->zoom->deleteMeeting($account, (string) $session->provider_meeting_id);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not delete an orphaned Zoom meeting.', ['meeting' => $session->provider_meeting_id, 'message' => $e->getMessage()]);
        }
    }
}
