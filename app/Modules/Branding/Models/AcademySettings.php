<?php

namespace App\Modules\Branding\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per academy: branding, contact details and email identity. The
 * academy's name itself stays on the tenant.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $tagline
 * @property string|null $description
 * @property string|null $logo_file_id
 * @property string|null $favicon_file_id
 * @property string $primary_color
 * @property string $accent_color
 * @property string $secondary_color
 * @property string|null $hero_image_file_id
 * @property string|null $footer_about
 * @property bool $show_in_showcase
 * @property string $heading_font
 * @property string $body_font
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $contact_whatsapp
 * @property string|null $contact_address
 * @property array<string, string> $social_links
 * @property string|null $email_from_name
 * @property string|null $email_reply_to
 * @property bool $show_m3een_footer
 * @property string|null $ga_measurement_id
 * @property string|null $meta_pixel_id
 * @property string $site_template
 * @property int|null $device_limit
 * @property bool $video_watermark
 * @property int $at_risk_inactive_days
 * @property bool $at_risk_parent_alerts
 * @property bool $ai_enabled
 * @property int $ai_student_daily_cap
 * @property bool $ai_parent_summaries
 * @property array<int, mixed> $grade_levels
 * @property bool $reviews_enabled
 * @property string|null $announcement_text
 * @property string|null $announcement_url
 * @property CarbonImmutable|null $announcement_until
 */
class AcademySettings extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const array SOCIAL_NETWORKS = ['facebook', 'instagram', 'youtube', 'x', 'tiktok', 'linkedin', 'telegram'];

    protected $table = 'academy_settings';

    protected $fillable = [
        'tagline', 'description', 'primary_color', 'accent_color', 'heading_font', 'body_font',
        'contact_email', 'contact_phone', 'contact_whatsapp', 'contact_address', 'social_links',
        'email_from_name', 'email_reply_to', 'show_m3een_footer', 'ga_measurement_id', 'meta_pixel_id',
        'secondary_color', 'footer_about', 'show_in_showcase', 'site_template', 'device_limit', 'video_watermark', 'grade_levels', 'reviews_enabled',
        'announcement_text', 'announcement_url', 'announcement_until', 'at_risk_inactive_days', 'at_risk_parent_alerts',
        'ai_enabled', 'ai_student_daily_cap', 'ai_parent_summaries',
    ];

    protected $attributes = [
        'social_links' => '{}',
        'site_template' => 'classic',
        'grade_levels' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'show_m3een_footer' => 'boolean',
            'show_in_showcase' => 'boolean',
            'device_limit' => 'integer',
            'video_watermark' => 'boolean',
            'grade_levels' => 'array',
            'reviews_enabled' => 'boolean',
            'announcement_until' => 'datetime',
            'at_risk_inactive_days' => 'integer',
            'at_risk_parent_alerts' => 'boolean',
            'ai_enabled' => 'boolean',
            'ai_student_daily_cap' => 'integer',
            'ai_parent_summaries' => 'boolean',
        ];
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'logo_file_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function favicon(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'favicon_file_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function heroImage(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'hero_image_file_id');
    }

    /**
     * The website templates this kind of academy may choose, from config
     * m3een.site_templates.
     *
     * @return list<string>
     */
    public static function templatesFor(string $tenantType): array
    {
        $keys = [];
        foreach ((array) config('m3een.site_templates') as $key => $template) {
            if (in_array($tenantType, $template['for'] ?? [], true)) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * The school grades of the academy in scope; empty when it does not
     * teach by grade.
     *
     * @return list<string>
     */
    public static function grades(): array
    {
        return array_values(array_map('strval', static::current()->grade_levels ?? []));
    }

    /** The settings row of the academy in scope, created with defaults if missing. */
    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }
}
