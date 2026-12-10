<?php

namespace App\Modules\Certificates\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A certificate issued for a completed course. The serial is what a
 * third party types into the academy's verify page.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrollment_id
 * @property string $student_membership_id
 * @property string $course_id
 * @property string|null $template_id
 * @property string $serial
 * @property string $student_name
 * @property string $course_title
 * @property CarbonImmutable $issued_at
 * @property string|null $issued_by
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_reason
 */
class Certificate extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = [
        'enrollment_id', 'student_membership_id', 'course_id', 'template_id', 'serial',
        'student_name', 'course_title', 'issued_at', 'issued_by', 'revoked_at', 'revoked_reason',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<CertificateTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'template_id');
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    /** @return BelongsTo<Membership, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'student_membership_id');
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }

    public function url(): string
    {
        return route('certificates.show', ['serial' => $this->serial], false);
    }
}
