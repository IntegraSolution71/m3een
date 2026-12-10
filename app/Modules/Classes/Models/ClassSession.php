<?php

namespace App\Modules\Classes\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One meeting of a class, in a room or (from part 4) online.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $class_group_id
 * @property string|null $teacher_membership_id
 * @property string|null $title
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $location
 * @property string|null $live_session_id
 * @property string $status
 */
class ClassSession extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['class_group_id', 'teacher_membership_id', 'title', 'starts_at', 'ends_at', 'location', 'status'];

    protected $attributes = ['status' => 'scheduled'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<ClassGroup, $this> */
    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'teacher_membership_id');
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function attendance(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
