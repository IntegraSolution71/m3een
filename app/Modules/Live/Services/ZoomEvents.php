<?php

namespace App\Modules\Live\Services;

use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Identity\Models\Membership;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Models\LiveSessionAttendee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Applies a verified Zoom webhook to the academy's live session. Runs
 * inside the academy's scope. Every event can arrive twice or out of
 * order, so each step is idempotent:
 *
 * - started / ended set a status and a time once;
 * - each join and leave is stored by its join time, so a repeat changes
 *   nothing, and minutes are recounted from the stored stretches;
 * - attendance is written only where no one has marked it by hand.
 */
class ZoomEvents
{
    /** Joining later than this after the start counts as late. */
    public const int LATE_AFTER_MINUTES = 10;

    public function __construct(private readonly LiveSessionService $sessions) {}

    /** @param  array<string, mixed>  $payload  the event's "payload" */
    public function apply(string $event, array $payload): void
    {
        $object = (array) ($payload['object'] ?? []);
        $meetingId = isset($object['id']) ? (string) $object['id'] : null;

        if ($meetingId === null || $meetingId === '') {
            return;
        }

        $session = LiveSession::query()
            ->where('provider', 'zoom')
            ->where('provider_meeting_id', $meetingId)
            ->first();

        if ($session === null) {
            return;
        }

        match ($event) {
            'meeting.started' => $this->started($session, $object),
            'meeting.ended' => $this->ended($session, $object),
            'meeting.participant_joined' => $this->joined($session, (array) ($object['participant'] ?? [])),
            'meeting.participant_left' => $this->left($session, (array) ($object['participant'] ?? [])),
            'recording.completed' => $this->recording($session, $object),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $object */
    private function started(LiveSession $session, array $object): void
    {
        if ($session->status !== 'scheduled') {
            return;
        }

        $session->forceFill(['status' => 'live', 'started_at' => $this->time($object['start_time'] ?? null) ?? now()])->save();
    }

    /** @param  array<string, mixed>  $object */
    private function ended(LiveSession $session, array $object): void
    {
        if ($session->status === 'cancelled') {
            return;
        }

        DB::transaction(function () use ($session, $object) {
            $endedAt = $this->time($object['end_time'] ?? null) ?? CarbonImmutable::now();

            if ($session->status !== 'ended') {
                $session->forceFill([
                    'status' => 'ended',
                    'started_at' => $session->started_at ?? $this->time($object['start_time'] ?? null) ?? $session->starts_at,
                    'ended_at' => $endedAt,
                ])->save();
            }

            // Anyone still inside left when the meeting ended.
            foreach ($session->attendees()->get() as $attendee) {
                $segments = $attendee->segments;
                $open = array_keys(array_filter($segments, fn ($left) => $left === null));

                if ($open !== []) {
                    foreach ($open as $joinedAt) {
                        $segments[$joinedAt] = $this->key($endedAt);
                    }
                    $this->store($attendee, $segments);
                }
            }

            $this->syncAttendance($session);
        });
    }

    /** @param  array<string, mixed>  $participant */
    private function joined(LiveSession $session, array $participant): void
    {
        $joinedAt = $this->time($participant['join_time'] ?? null);
        if ($joinedAt === null) {
            return;
        }

        $attendee = $this->attendee($session, $participant);
        $segments = $attendee->segments;
        $segments[$this->key($joinedAt)] ??= null;

        $this->store($attendee, $segments);
    }

    /** @param  array<string, mixed>  $participant */
    private function left(LiveSession $session, array $participant): void
    {
        $leftAt = $this->time($participant['leave_time'] ?? null);
        if ($leftAt === null) {
            return;
        }

        $attendee = $this->attendee($session, $participant);
        $segments = $attendee->segments;
        $joinedAt = $this->time($participant['join_time'] ?? null);

        if ($joinedAt !== null) {
            $segments[$this->key($joinedAt)] = $this->key($leftAt);
        } else {
            // Close the latest stretch that began before this leave.
            $open = array_filter($segments, fn ($left, $joined) => $left === null && $joined <= $this->key($leftAt), ARRAY_FILTER_USE_BOTH);
            if ($open === []) {
                return;
            }
            ksort($open);
            $segments[array_key_last($open)] = $this->key($leftAt);
        }

        $this->store($attendee, $segments);
    }

    /** @param  array<string, mixed>  $object */
    private function recording(LiveSession $session, array $object): void
    {
        $url = $object['share_url'] ?? null;
        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            return;
        }

        $first = $session->recording_ready_at === null;
        $passcode = $object['recording_play_passcode'] ?? $object['password'] ?? null;

        $session->forceFill([
            'recording_url' => $url,
            'recording_passcode_enc' => is_string($passcode) && $passcode !== '' ? $passcode : null,
            'recording_ready_at' => $session->recording_ready_at ?? now(),
        ])->save();

        if ($first) {
            $this->sessions->notifyInvited($session, 'live_recording');
        }
    }

    /**
     * The attendee row for a Zoom participant: matched to a member of the
     * academy by email, else kept under their email or name.
     *
     * @param  array<string, mixed>  $participant
     */
    private function attendee(LiveSession $session, array $participant): LiveSessionAttendee
    {
        $email = is_string($participant['email'] ?? null) ? mb_strtolower(trim($participant['email'])) : '';
        $name = is_string($participant['user_name'] ?? null) ? mb_substr(trim($participant['user_name']), 0, 200) : '';

        $membershipId = $email === '' ? null : Membership::query()
            ->whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [$email]))
            ->value('id');

        $key = $membershipId ?? ($email !== '' ? 'email:'.$email : 'name:'.mb_strtolower($name !== '' ? $name : 'unknown'));

        $attendee = LiveSessionAttendee::query()->firstOrNew([
            'live_session_id' => $session->id,
            'participant_key' => mb_substr($key, 0, 255),
        ]);
        $attendee->membership_id ??= $membershipId;
        $attendee->display_name ??= $name !== '' ? $name : null;

        return $attendee;
    }

    /** @param  array<string, string|null>  $segments */
    private function store(LiveSessionAttendee $attendee, array $segments): void
    {
        ksort($segments);
        $seconds = 0;
        $lastLeft = null;

        foreach ($segments as $joined => $left) {
            if ($left !== null) {
                $seconds += max(0, CarbonImmutable::parse($left)->getTimestamp() - CarbonImmutable::parse($joined)->getTimestamp());
                $lastLeft = $lastLeft === null || $left > $lastLeft ? $left : $lastLeft;
            }
        }

        $attendee->fill([
            'segments' => $segments,
            'first_joined_at' => $segments === [] ? null : CarbonImmutable::parse((string) array_key_first($segments)),
            'last_left_at' => $lastLeft === null ? null : CarbonImmutable::parse($lastLeft),
            'minutes' => intdiv($seconds, 60),
        ])->save();
    }

    /**
     * For a class meeting: present (or late) for the class's students who
     * joined, absent for those who never did. Marks made by hand stay.
     */
    private function syncAttendance(LiveSession $session): void
    {
        if ($session->class_session_id === null || $session->class_group_id === null) {
            return;
        }

        $students = ClassGroupMember::query()->where('class_group_id', $session->class_group_id)->pluck('student_membership_id');
        $manual = AttendanceRecord::query()
            ->where('class_session_id', $session->class_session_id)
            ->where('source', 'manual')
            ->pluck('student_membership_id')
            ->all();
        $attendees = $session->attendees()->whereNotNull('membership_id')->whereNotNull('first_joined_at')->get()->keyBy('membership_id');
        $lateAfter = $session->starts_at->addMinutes(self::LATE_AFTER_MINUTES);

        foreach ($students as $studentId) {
            if (in_array($studentId, $manual, true)) {
                continue;
            }

            $attendee = $attendees->get($studentId);
            $status = match (true) {
                $attendee === null => 'absent',
                $attendee->first_joined_at->greaterThan($lateAfter) => 'late',
                default => 'present',
            };

            AttendanceRecord::query()->updateOrCreate(
                ['class_session_id' => $session->class_session_id, 'student_membership_id' => $studentId],
                ['status' => $status, 'source' => 'zoom', 'marked_by' => null],
            );
        }
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    private function key(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
