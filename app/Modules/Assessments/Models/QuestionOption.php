<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An option of a choice question. True/false questions keep the texts
 * "true" and "false", which the screens translate.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $question_id
 * @property string $text
 * @property bool $is_correct
 * @property int $position
 */
class QuestionOption extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['question_id', 'text', 'is_correct', 'position'];

    protected function casts(): array
    {
        return ['is_correct' => 'boolean', 'position' => 'integer'];
    }
}
