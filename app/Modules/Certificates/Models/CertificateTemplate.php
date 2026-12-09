<?php

namespace App\Modules\Certificates\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The wording and look of an academy's certificates. The body may use
 * :student, :course and :date, filled in when the certificate is shown.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $heading
 * @property string $body
 * @property string|null $signature_name
 * @property string|null $signature_title
 * @property string|null $accent_color
 * @property string $locale
 * @property bool $is_default
 */
class CertificateTemplate extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['name', 'heading', 'body', 'signature_name', 'signature_title', 'accent_color', 'locale', 'is_default'];

    protected $attributes = ['locale' => 'ar', 'is_default' => false];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
