<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\PageViews;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Models\Page;
use App\Modules\Branding\Services\PageBlocks;
use App\Modules\Branding\Services\SiteSections;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's public site on its own host: home, about and contact. The
 * course catalogue is in the Learning module. Branding comes from the shared "brand" prop.
 */
class SiteController extends Controller
{
    public function home(): Response
    {
        app(PageViews::class)->record(request(), 'home');

        return $this->page('home');
    }

    public function about(): Response
    {
        return $this->page('about');
    }

    public function contact(): Response
    {
        return $this->page('contact');
    }

    public function terms(): Response
    {
        return $this->page('terms');
    }

    public function privacy(): Response
    {
        return $this->page('privacy');
    }

    private function page(string $slug): Response
    {
        $page = Page::findPublished($slug, app()->getLocale());

        abort_if($page === null && $slug !== 'home', 404);

        $blocks = PageBlocks::visible($page->blocks ?? []);

        return Inertia::render('site/page', [
            'slug' => $slug,
            'page' => $page === null ? null : [
                'title' => $page->title,
                'locale' => $page->locale,
                'blocks' => $blocks,
            ],
            // What each data section shows, read now from the academy's records.
            'sectionData' => app(SiteSections::class)->resolve($blocks, AcademySettings::current()->site_template),
        ]);
    }
}
