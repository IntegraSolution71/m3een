<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branding\Models\Page;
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

    public function edit(string $slug, string $locale): Response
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
        ]);
    }

    public function update(Request $request, string $slug, string $locale): RedirectResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'blocks' => ['present', 'array', 'max:12'],
            'blocks.*.type' => ['required', Rule::in(Page::BLOCK_TYPES)],
            'blocks.*.heading' => ['nullable', 'string', 'max:160'],
            'blocks.*.body' => ['nullable', 'string', 'max:5000'],
            'blocks.*.cta_label' => ['nullable', 'string', 'max:60'],
            // A path on the academy's own site or an https link; never javascript: or //host.
            'blocks.*.cta_href' => ['nullable', 'string', 'max:255', 'regex:#^(/(?!/)[^\s]*|https://[^\s]+)$#'],
            'blocks.*.items' => ['nullable', 'array', 'max:12'],
            'blocks.*.items.*' => ['nullable', 'string', 'max:160'],
        ]);

        if ($slug === 'home' && $data['status'] === 'draft') {
            $data['status'] = 'published';
        }

        $page = Page::query()->firstOrNew(['slug' => $slug, 'locale' => $locale]);
        $page->fill([
            'title' => $data['title'],
            'status' => $data['status'],
            'blocks' => array_map(self::cleanBlock(...), $data['blocks']),
            'published_at' => $data['status'] === 'published' ? ($page->published_at ?? now()) : null,
        ])->save();

        return back()->with('status', 'page-saved');
    }

    /**
     * Keeps only the fields a block type uses.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function cleanBlock(array $block): array
    {
        $fields = match ($block['type']) {
            'hero', 'cta' => ['heading', 'body', 'cta_label', 'cta_href'],
            'text' => ['heading', 'body'],
            'features' => ['heading', 'items'],
            default => [],
        };

        $clean = ['type' => $block['type']];

        foreach ($fields as $field) {
            $value = $block[$field] ?? null;
            $clean[$field] = is_array($value) ? array_values(array_filter($value, fn ($v) => trim((string) $v) !== '')) : $value;
        }

        return $clean;
    }
}
