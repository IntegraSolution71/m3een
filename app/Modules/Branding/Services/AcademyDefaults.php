<?php

namespace App\Modules\Branding\Services;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Models\Page;
use App\Modules\Tenancy\Models\Tenant;

/**
 * What a new academy starts with: a settings row and three published
 * pages (home, about, contact) in the academy's language, so its site
 * works the moment it is created. Runs inside the academy's scope.
 */
class AcademyDefaults
{
    public function create(Tenant $tenant): void
    {
        AcademySettings::query()->create([]);

        $locale = in_array($tenant->default_locale, config('m3een.locales'), true) ? $tenant->default_locale : 'ar';

        foreach ($this->pages($tenant->name, $locale) as $slug => [$title, $blocks]) {
            Page::query()->create([
                'slug' => $slug,
                'locale' => $locale,
                'title' => $title,
                'blocks' => $blocks,
                'status' => 'published',
                'published_at' => now(),
            ]);
        }
    }

    /** @return array<string, array{0: string, 1: list<array<string, mixed>>}> */
    private function pages(string $name, string $locale): array
    {
        $t = fn (string $text, array $replace = []) => __($text, $replace, $locale);

        return [
            'home' => [$name, [
                ['type' => 'hero', 'heading' => $t('Welcome to :name', ['name' => $name]), 'body' => $t('Learn with us online, at your own pace.'), 'cta_label' => $t('Browse courses'), 'cta_href' => '/courses'],
                ['type' => 'features', 'heading' => $t('Why learn with us'), 'items' => [
                    $t('Recorded lessons you can watch any time'),
                    $t('Live sessions with your teachers'),
                    $t('Certificates when you finish'),
                ]],
            ]],
            'about' => [$t('About us'), [
                ['type' => 'text', 'heading' => $t('About :name', ['name' => $name]), 'body' => $t('Tell your students who you are and what you teach.')],
            ]],
            'contact' => [$t('Contact us'), [
                ['type' => 'text', 'heading' => $t('Get in touch'), 'body' => $t('We are happy to answer your questions.')],
            ]],
        ];
    }
}
