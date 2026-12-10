<?php

namespace App\Modules\People\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A teacher's public face in the academy: headline, bio, specialties and
 * photo. Shown on the academy's teachers page and course pages only when
 * is_public is on.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $membership_id
 * @property string|null $headline
 * @property string|null $bio
 * @property string|null $specialties
 * @property string|null $photo_file_id
 * @property bool $is_public
 * @property int $sort_order
 */
class TeacherProfile extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['membership_id', 'headline', 'bio', 'specialties', 'photo_file_id', 'is_public', 'sort_order'];

    protected $attributes = ['is_public' => false, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_file_id === null ? null : route('teacher.photo', ['profile' => $this->id], false);
    }
}
