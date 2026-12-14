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

    /**
     * The full default homepage for an academy, in one language; offered in
     * the page editor to academies created before the website template.
     *
     * @return list<array<string, mixed>>
     */
    public function homeBlocks(string $name, string $locale): array
    {
        return $this->pages($name, $locale)['home'][1];
    }

    /** @return array<string, array{0: string, 1: list<array<string, mixed>>}> */
    private function pages(string $name, string $locale): array
    {
        $t = fn (string $text, array $replace = []) => __($text, $replace, $locale);

        return [
            'home' => [$name, [
                ['type' => 'hero', 'heading' => $t('Welcome to :name', ['name' => $name]), 'body' => $t('Learn with us online, at your own pace.'), 'cta_label' => $t('Browse courses'), 'cta_href' => '/courses', 'cta2_label' => $t('Join the academy'), 'cta2_href' => '/register'],
                ['type' => 'categories', 'heading' => $t('Browse by category'), 'limit' => 8],
                ['type' => 'courses', 'heading' => $t('Featured courses'), 'body' => $t('Our newest courses'), 'source' => 'latest', 'limit' => 8],
                ['type' => 'teachers', 'heading' => $t('Our teachers'), 'limit' => 4],
                ['type' => 'features', 'heading' => $t('Why learn with us'), 'items' => [
                    $t('Recorded lessons you can watch any time'),
                    $t('Live sessions with your teachers'),
                    $t('Exams with instant results'),
                    $t('Certificates when you finish'),
                ]],
                ['type' => 'steps', 'heading' => $t('Your learning journey'), 'items' => [
                    $t('Choose a course'),
                    $t('Create your account'),
                    $t('Enroll and pay the academy directly'),
                    $t('Follow lessons and exams'),
                    $t('Receive your certificate'),
                ]],
                ['type' => 'stats', 'show' => ['courses', 'lessons', 'students', 'teachers']],
                ['type' => 'cta', 'heading' => $t('Start learning today'), 'body' => $t('Create your free account and try the preview lessons.'), 'cta_label' => $t('Create an account'), 'cta_href' => '/register'],
            ]],
            'about' => [$t('About us'), [
                ['type' => 'text', 'heading' => $t('About :name', ['name' => $name]), 'body' => $t('Tell your students who you are and what you teach.')],
            ]],
            'contact' => [$t('Contact us'), [
                ['type' => 'contact', 'heading' => $t('Get in touch'), 'body' => $t('We are happy to answer your questions.')],
            ]],
        ];
    }
}
