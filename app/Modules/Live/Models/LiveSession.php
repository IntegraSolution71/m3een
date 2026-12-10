<?php

namespace App\Modules\Live\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A live class: a Zoom meeting on the academy's own account, or any
 * meeting link. Invited: the class's students, or the course's students.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $title
 * @property string|null $description
 * @property string|null $course_id
 * @property string|null $class_group_id
 * @property string|null $class_session_id
 * @property string|null $host_membership_id
 * @property CarbonImmutable $starts_at
 * @property int $duration_minutes
 * @property string $provider
 * @property string|null $provider_meeting_id
 * @property string|null $join_url
 * @property string|null $passcode_enc
 * @property string $status
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $recording_url
 * @property string|null $recording_passcode_enc
 * @property CarbonImmutable|null $recording_ready_at
 * @property CarbonImmutable|null $reminder_sent_at
 * @property string|null $created_by
 */
class LiveSession extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array STATUSES = ['scheduled', 'live', 'ended', 'cancelled'];

    /** Students may join this long before the start. */
    public const int OPENS_MINUTES_BEFORE = 15;

    protected $fillable = [
        'title', 'description', 'course_id', 'class_group_id', 'class_session_id', 'host_membership_id',
        'starts_at', 'duration_minutes', 'provider', 'provider_meeting_id', 'join_url', 'passcode_enc',
        'status', 'started_at', 'ended_at', 'recording_url', 'recording_passcode_enc', 'recording_ready_at',
        'reminder_sent_at', 'created_by',
    ];

    protected $hidden = ['passcode_enc', 'recording_passcode_enc'];

    protected $attributes = ['status' => 'scheduled'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'passcode_enc' => 'encrypted',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'recording_passcode_enc' => 'encrypted',
            'recording_ready_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    /** @return BelongsTo<ClassGroup, $this> */
    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class)->withTrashed();
    }

    /** @return BelongsTo<ClassSession, $this> */
    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'host_membership_id');
    }

    /** @return HasMany<LiveSessionAttendee, $this> */
    public function attendees(): HasMany
    {
        return $this->hasMany(LiveSessionAttendee::class);
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->starts_at->addMinutes($this->duration_minutes);
    }

    /** Can students join now (from shortly before the start until the end)? */
    public function isJoinable(): bool
    {
        if ($this->status === 'cancelled' || $this->status === 'ended' || $this->join_url === null) {
            return false;
        }

        $now = now();

        return $this->status === 'live'
            || ($now->greaterThanOrEqualTo($this->starts_at->subMinutes(self::OPENS_MINUTES_BEFORE)) && $now->lessThan($this->endsAt()));
    }

    /**
     * The record as permission checks see it: the class's scope when it
     * belongs to a class, else the course's; the host counts as owner.
     */
    public function scopeFor(?string $membershipId): ResourceScope
    {
        $base = $this->classGroup?->scopeFor() ?? $this->course?->scopeFor($membershipId) ?? new ResourceScope;

        return new ResourceScope(
            branchId: $base->branchId,
            departmentId: $base->departmentId,
            ownerMembershipId: $membershipId !== null && $membershipId === $this->host_membership_id ? $membershipId : $base->ownerMembershipId,
            assignedMembershipIds: $base->assignedMembershipIds,
        );
    }
}
