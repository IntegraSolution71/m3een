<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Models\Page;
use App\Modules\Branding\Services\PageBlocks;
use App\Modules\Branding\Services\Theme;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantFileStore;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's brand: name, tagline, logo, favicon, colours, fonts,
 * contact details and social links (permission settings.manage).
 */
class BrandingController extends Controller
{
    private const string HEX = '/^#[0-9A-Fa-f]{6}$/';

    private const string PHONE = '/^\+?[0-9 ()\-]{6,20}$/';

    public function edit(TenantContext $context, Theme $theme): Response
    {
        $this->authorize('settings.manage');

        $settings = AcademySettings::current();

        return Inertia::render('manage/branding', [
            'settings' => [
                'name' => $context->require()->name,
                ...$settings->only([
                    'tagline', 'description', 'primary_color', 'accent_color', 'heading_font', 'body_font',
                    'contact_email', 'contact_phone', 'contact_whatsapp', 'contact_address', 'show_m3een_footer',
                    'footer_about', 'show_in_showcase',
                ]),
                'secondary_color' => $settings->secondary_color ?? '#2563EB',
                'site_template' => $settings->site_template ?? 'classic',
                'social_links' => (object) ($settings->social_links ?? []),
            ],
            'preview' => $theme->forAcademy($context->require(), $settings),
            'canHideFooter' => $theme->canHideFooter($context->require()),
            'fonts' => self::fonts(),
            'templates' => self::templates($context->require()->type),
            'socialNetworks' => AcademySettings::SOCIAL_NETWORKS,
            'limits' => [
                'logoKb' => config('m3een.branding.logo_max_kb'),
                'faviconKb' => config('m3een.branding.favicon_max_kb'),
                'heroKb' => config('m3een.branding.hero_max_kb', 2048),
            ],
        ]);
    }

    /** @return list<array{key: string, label: string, family: string}> */
    private static function fonts(): array
    {
        $fonts = [];

        foreach ((array) config('m3een.branding.fonts') as $key => $font) {
            $fonts[] = ['key' => (string) $key, 'label' => (string) $font['label'], 'family' => (string) $font['family']];
        }

        return $fonts;
    }

    /**
     * The templates this academy may choose, with what each one suggests.
     *
     * @return list<array{key: string, style: array<string, string>, order: list<string>}>
     */
    private static function templates(string $tenantType): array
    {
        $all = (array) config('m3een.site_templates');

        return array_map(fn (string $key) => [
            'key' => $key,
            'style' => $all[$key]['style'],
            'order' => $all[$key]['order'],
        ], AcademySettings::templatesFor($tenantType));
    }

    /**
     * Switches the website template. Content is never touched; optionally
     * the template's colours and fonts are applied, and the homepage
     * sections (every language) are put in the template's suggested order.
     */
    public function template(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorize('settings.manage');

        $tenant = $context->require();
        $data = $request->validate([
            'template' => ['required', 'string', Rule::in(AcademySettings::templatesFor($tenant->type))],
            'apply_style' => ['boolean'],
            'arrange_home' => ['boolean'],
        ]);
        $template = config('m3een.site_templates.'.$data['template']);

        DB::transaction(function () use ($data, $template) {
            $settings = AcademySettings::current();
            $settings->fill(['site_template' => $data['template']]);
            if ($data['apply_style'] ?? false) {
                $settings->fill($template['style']);
            }
            $settings->save();

            if ($data['arrange_home'] ?? false) {
                foreach (Page::query()->where('slug', 'home')->get() as $page) {
                    $page->blocks = PageBlocks::arrange($page->blocks, $template['order']);
                    $page->save();
                }
            }
        });

        return back()->with('status', 'template-saved');
    }

    public function update(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'primary_color' => ['required', 'regex:'.self::HEX],
            'accent_color' => ['required', 'regex:'.self::HEX],
            'secondary_color' => ['nullable', 'regex:'.self::HEX],
            'footer_about' => ['nullable', 'string', 'max:500'],
            'show_in_showcase' => ['boolean'],
            'heading_font' => ['required', Rule::in(array_keys(config('m3een.branding.fonts')))],
            'body_font' => ['required', Rule::in(array_keys(config('m3een.branding.fonts')))],
            'contact_email' => ['nullable', 'email:rfc', 'max:255'],
            'contact_phone' => ['nullable', 'regex:'.self::PHONE],
            'contact_whatsapp' => ['nullable', 'regex:'.self::PHONE],
            'contact_address' => ['nullable', 'string', 'max:500'],
            'social_links' => ['nullable', 'array:'.implode(',', AcademySettings::SOCIAL_NETWORKS)],
            'social_links.*' => ['nullable', 'url:https', 'max:255'],
            'show_m3een_footer' => ['boolean'],
        ]);

        DB::transaction(function () use ($data, $context) {
            $tenant = $context->require();
            $tenant->name = $data['name'];
            $tenant->save();

            $settings = AcademySettings::current();
            $settings->fill([
                ...collect($data)->except(['name', 'social_links'])->all(),
                'primary_color' => strtoupper($data['primary_color']),
                'accent_color' => strtoupper($data['accent_color']),
                'secondary_color' => strtoupper($data['secondary_color'] ?? '#2563EB'),
                'show_in_showcase' => (bool) ($data['show_in_showcase'] ?? false),
                'social_links' => array_filter($data['social_links'] ?? []),
                'show_m3een_footer' => (bool) ($data['show_m3een_footer'] ?? true) || ! app(Entitlements::class)->allows('hide_powered_by'),
            ])->save();
        });

        return back()->with('status', 'branding-saved');
    }

    /** The settings column and relation for each uploadable kind. */
    private const array ASSETS = [
        'logo' => ['logo_file_id', 'logo', StoredFile::PURPOSE_LOGO],
        'favicon' => ['favicon_file_id', 'favicon', StoredFile::PURPOSE_FAVICON],
        'hero' => ['hero_image_file_id', 'heroImage', StoredFile::PURPOSE_PAGE_IMAGE],
    ];

    /** Uploads the logo, favicon or homepage cover image, replacing the previous one. */
    public function upload(Request $request, string $kind, TenantFileStore $files): RedirectResponse
    {
        $this->authorize('settings.manage');

        // SVG is refused on purpose: it can carry script.
        $rules = match ($kind) {
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.config('m3een.branding.logo_max_kb'), 'dimensions:min_width=32,min_height=32,max_width=4000,max_height=4000'],
            'hero' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.config('m3een.branding.hero_max_kb', 2048), 'dimensions:min_width=800,min_height=300,max_width=6000,max_height=6000'],
            default => ['required', 'file', 'mimes:png,ico', 'max:'.config('m3een.branding.favicon_max_kb')],
        };
        [$column, $relation, $purpose] = self::ASSETS[$kind];

        $upload = $request->validate(['file' => $rules])['file'];

        DB::transaction(function () use ($column, $relation, $purpose, $upload, $files, $request) {
            $settings = AcademySettings::current();
            $previous = $settings->{$relation};

            $file = $files->store($upload, $purpose, $request->user()?->getAuthIdentifier());
            $settings->forceFill([$column => $file->id])->save();

            $files->delete($previous);
        });

        return back()->with('status', $kind.'-uploaded');
    }

    public function removeAsset(string $kind, TenantFileStore $files): RedirectResponse
    {
        $this->authorize('settings.manage');

        [$column, $relation] = self::ASSETS[$kind];

        DB::transaction(function () use ($column, $relation, $files) {
            $settings = AcademySettings::current();
            $previous = $settings->{$relation};
            $settings->forceFill([$column => null])->save();
            $files->delete($previous);
        });

        return back()->with('status', $kind.'-removed');
    }
}
