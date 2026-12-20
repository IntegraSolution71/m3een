<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One more attempt at an exam for one student, given by staff.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $assessment_id
 * @property string $student_membership_id
 * @property string|null $granted_by
 * @property string|null $reason
 * @property CarbonImmutable $created_at
 */
class ExtraAttempt extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'assessment_extra_attempts';

    protected $fillable = ['assessment_id', 'student_membership_id', 'granted_by', 'reason'];

    /** @return BelongsTo<Membership, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'student_membership_id');
    }
}
