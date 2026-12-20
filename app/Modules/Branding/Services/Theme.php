<?php

namespace App\Modules\Branding\Services;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;

/**
 * The academy's brand as the browser needs it: names, asset URLs, colours
 * with readable text colours worked out for them, and font families from
 * the allow-list. Shared with every page on the academy's host.
 */
class Theme
{
    /** @return array<string, mixed> */
    public function forAcademy(Tenant $tenant, AcademySettings $settings): array
    {
        $fonts = config('m3een.branding.fonts');

        return [
            'name' => $tenant->name,
            // The ready-made website design; every public page follows it.
            'template' => $settings->site_template ?? 'classic',
            'tagline' => $settings->tagline,
            'logoUrl' => $this->assetUrl($settings->logo_file_id),
            'faviconUrl' => $this->assetUrl($settings->favicon_file_id),
            'colors' => [
                'primary' => $settings->primary_color,
                'primaryForeground' => self::readableTextOn($settings->primary_color),
                'accent' => $settings->accent_color,
                'accentForeground' => self::readableTextOn($settings->accent_color),
                'secondary' => $settings->secondary_color ?? '#2563EB',
                'secondaryForeground' => self::readableTextOn($settings->secondary_color ?? '#2563EB'),
            ],
            'heroImageUrl' => $this->assetUrl($settings->hero_image_file_id),
            'description' => $settings->description,
            'footerAbout' => $settings->footer_about,
            'fonts' => [
                'heading' => $fonts[$settings->heading_font]['family'] ?? $fonts['ibm-plex-sans-arabic']['family'],
                'body' => $fonts[$settings->body_font]['family'] ?? $fonts['ibm-plex-sans-arabic']['family'],
            ],
            'contact' => [
                'email' => $settings->contact_email,
                'phone' => $settings->contact_phone,
                'whatsapp' => $settings->contact_whatsapp,
                'address' => $settings->contact_address,
            ],
            'social' => (object) array_filter($settings->social_links ?? []),
            // The announcement bar, while it runs.
            'announcement' => $settings->announcement_text !== null && ($settings->announcement_until === null || $settings->announcement_until->isFuture())
                ? ['text' => $settings->announcement_text, 'url' => $settings->announcement_url]
                : null,
            // Hiding "Powered by M3een" is a plan feature.
            'showM3eenFooter' => $settings->show_m3een_footer || ! $this->canHideFooter($tenant),
        ];
    }

    public function canHideFooter(Tenant $tenant): bool
    {
        if (app(TenantContext::class)->id() !== $tenant->id) {
            return false;
        }

        return app(Entitlements::class)->allows('hide_powered_by');
    }

    private function assetUrl(?string $fileId): ?string
    {
        return $fileId === null ? null : route('academy.asset', ['file' => $fileId], absolute: false);
    }

    /**
     * Black or white, whichever has the higher WCAG contrast ratio against
     * the given colour.
     */
    public static function readableTextOn(string $hex): string
    {
        $l = self::luminance($hex);

        return (1.05 / ($l + 0.05)) >= (($l + 0.05) / 0.05) ? '#FFFFFF' : '#000000';
    }

    /** WCAG contrast ratio between two #RRGGBB colours. */
    public static function contrast(string $a, string $b): float
    {
        [$hi, $lo] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = array_map(function (string $pair) {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
