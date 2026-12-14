<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message from staff to a group: the whole academy, all students, all
 * parents, all staff, one course's students or one class's students
 * (optionally with their parents).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $author_membership_id
 * @property string $audience
 * @property string|null $course_id
 * @property string|null $class_group_id
 * @property bool $include_parents
 * @property string $title
 * @property string $body
 * @property bool $send_email
 * @property bool $send_messages
 * @property int $recipients_count
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable $created_at
 */
class Announcement extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array AUDIENCES = ['academy', 'students', 'parents', 'staff', 'course', 'class'];

    /** Audiences that reach the whole academy and need an academy-wide grant. */
    public const array ACADEMY_AUDIENCES = ['academy', 'students', 'parents', 'staff'];

    protected $fillable = [
        'author_membership_id', 'audience', 'course_id', 'class_group_id', 'include_parents',
        'title', 'body', 'send_email', 'send_messages', 'recipients_count', 'published_at',
    ];

    protected $attributes = ['include_parents' => false, 'send_email' => false, 'send_messages' => false, 'recipients_count' => 0];

    protected function casts(): array
    {
        return [
            'include_parents' => 'boolean',
            'send_email' => 'boolean',
            'send_messages' => 'boolean',
            'recipients_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Membership, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_membership_id');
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
}
