<?php

namespace App\Modules\People\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the academy knows about a student beyond their account: contact
 * phone, grade, school and staff notes. One per student membership.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $membership_id
 * @property string|null $phone
 * @property CarbonImmutable|null $birth_date
 * @property string|null $grade
 * @property string|null $school
 * @property string|null $notes
 */
class StudentProfile extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['membership_id', 'phone', 'birth_date', 'grade', 'school', 'notes'];

    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
