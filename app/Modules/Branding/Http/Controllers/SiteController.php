<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\PageViews;
use App\Modules\Branding\Models\Page;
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

    private function page(string $slug): Response
    {
        $page = Page::findPublished($slug, app()->getLocale());

        abort_if($page === null && $slug !== 'home', 404);

        return Inertia::render('site/page', [
            'slug' => $slug,
            'page' => $page === null ? null : [
                'title' => $page->title,
                'locale' => $page->locale,
                'blocks' => $page->blocks,
            ],
        ]);
    }
}
