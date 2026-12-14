<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branding\Models\Page;
use App\Modules\Branding\Services\AcademyDefaults;
use App\Modules\Branding\Services\PageBlocks;
use App\Modules\Branding\Services\SiteSections;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Services\CourseCards;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editing the academy's public pages (home, about, contact), one version
 * per language (permission settings.manage).
 */
class PageController extends Controller
{
    public function index(): Response
    {
        $this->authorize('settings.manage');

        $pages = Page::query()->get(['id', 'slug', 'locale', 'title', 'status', 'updated_at']);

        return Inertia::render('manage/pages/index', [
            'slugs' => Page::SYSTEM_SLUGS,
            'locales' => config('m3een.locales'),
            'pages' => $pages->map(fn (Page $p) => $p->only(['slug', 'locale', 'title', 'status']))->values(),
        ]);
    }

    public function edit(string $slug, string $locale, TenantContext $context, SiteSections $sections, AcademyDefaults $defaults): Response
    {
        $this->authorize('settings.manage');

        $page = Page::query()->where('slug', $slug)->where('locale', $locale)->first();
        // A language the academy has not written yet starts from another language's copy.
        $template = $page ?? Page::findPublished($slug, $locale) ?? Page::query()->where('slug', $slug)->first();

        return Inertia::render('manage/pages/edit', [
            'slug' => $slug,
            'locale' => $locale,
            'exists' => $page !== null,
            'page' => [
                'title' => $template->title ?? '',
                'status' => $page->status ?? 'published',
                'blocks' => $template->blocks ?? [],
            ],
            'blockTypes' => Page::BLOCK_TYPES,
            'stats' => PageBlocks::STATS,
            // What the editor's live preview and pickers need, from this academy only.
            'catalog' => [
                'categories' => $sections->categories(12)['categories'],
                'courses' => CourseCards::cards(CourseCards::withCardData(Course::query()->listed())->orderByDesc('published_at')->limit(60)->get()),
                'teachers' => $sections->teachers(['limit' => 12])['teachers'],
                'stats' => $sections->stats(PageBlocks::STATS)['stats'],
            ],
            'defaultHome' => $slug === 'home' ? $defaults->homeBlocks($context->require()->name, $locale) : null,
        ]);
    }

    public function update(Request $request, string $slug, string $locale): RedirectResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            ...PageBlocks::rules(),
        ]);

        if ($slug === 'home' && $data['status'] === 'draft') {
            $data['status'] = 'published';
        }

        $page = Page::query()->firstOrNew(['slug' => $slug, 'locale' => $locale]);
        $page->fill([
            'title' => $data['title'],
            'status' => $data['status'],
            'blocks' => array_map(PageBlocks::clean(...), $data['blocks']),
            'published_at' => $data['status'] === 'published' ? ($page->published_at ?? now()) : null,
        ])->save();

        return back()->with('status', 'page-saved');
    }
}
