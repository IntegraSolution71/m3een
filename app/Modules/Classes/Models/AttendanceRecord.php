<?php

namespace App\Modules\Classes\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $class_session_id
 * @property string $student_membership_id
 * @property string $status
 * @property string $source
 * @property string|null $note
 * @property string|null $marked_by
 */
class AttendanceRecord extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array STATUSES = ['present', 'late', 'absent', 'excused'];

    protected $fillable = ['class_session_id', 'student_membership_id', 'status', 'source', 'note', 'marked_by'];

    protected $attributes = ['source' => 'manual'];

    /** @return BelongsTo<ClassSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }
}
