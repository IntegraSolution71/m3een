<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Models\Page;
use App\Modules\Branding\Services\SiteSections;
use App\Modules\Branding\Services\Theme;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\PlatformStaff;
use App\Modules\Library\Models\LibraryPost;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly Theme $theme,
    ) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $tenant = $this->context->tenant();
        $membership = $tenant !== null && $user !== null ? $this->context->membershipFor($user->id) : null;
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            // The brand shown is the academy's on its own site, M3een elsewhere.
            'name' => $tenant->name ?? config('app.name'),
            'zone' => HostZone::current()->value,
            'academy' => $tenant === null ? null : [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'type' => $tenant->type,
                'status' => $tenant->status,
            ],
            // The academy's white-label brand on its own host; null elsewhere.
            'brand' => $tenant === null ? null : $this->theme->forAcademy($tenant, AcademySettings::current()),
            'auth' => [
                'user' => $user,
                'membership' => $membership === null ? null : [
                    'id' => $membership->id,
                    'status' => $membership->status,
                    'roles' => $membership->roleKeys(),
                    'permissions' => $this->authorizer->permissionKeys($membership),
                    // Permissions held across the whole academy (scope "all").
                    'everywhere' => array_values(array_unique(array_map(
                        fn ($grant) => $grant->permission,
                        array_filter($this->authorizer->grants($membership), fn ($grant) => $grant->scope === 'all'),
                    ))),
                    // A teacher with an earnings share on any course (for "My earnings").
                    'hasEarnings' => CourseInstructor::query()->where('membership_id', $membership->id)->whereNotNull('revenue_share_percent')->exists(),
                ],
                // M3een staff permissions, on admin.m3een.io only.
                'platform' => HostZone::current() === HostZone::Admin && $user !== null
                    ? (PlatformStaff::query()->find($user->id)?->permissionKeys() ?? [])
                    : [],
            ],
            // Unread notifications in this academy, for the bell.
            'unreadNotifications' => fn () => $membership === null ? 0 : Notification::query()
                ->where('membership_id', $membership->id)
                ->whereNull('read_at')
                ->count(),
            'locale' => $locale,
            'dir' => in_array($locale, config('m3een.rtl_locales'), true) ? 'rtl' : 'ltr',
            'locales' => config('m3een.locales'),
            'translations' => fn () => $this->translations($locale),
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // A notice set by M3een staff (admin.m3een.io/settings/platform).
            // The academy's own analytics ids, on its public site pages only.
            'tracking' => fn () => $this->tracking($request),
            // Header and footer links of the academy's public site.
            'siteNav' => fn () => $this->context->tenant() !== null && $request->routeIs('home', 'site.*')
                ? $this->siteNav()
                : null,
            'platformBanner' => function () use ($locale) {
                $banner = app(PlatformSettings::class)->get('banner');

                return is_array($banner) ? ($banner[$locale] ?? $banner['en'] ?? $banner['ar'] ?? null) : null;
            },
        ];
    }

    /** @return array{categories: list<array<string, mixed>>, pages: list<string>, library: bool} */
    private function siteNav(): array
    {
        return [
            'categories' => app(SiteSections::class)->categories(6)['categories'],
            // Optional pages the academy has published (terms, privacy, about).
            'pages' => array_values(Page::query()
                ->whereIn('slug', ['about', 'terms', 'privacy'])
                ->where('status', 'published')
                ->distinct()
                ->pluck('slug')
                ->all()),
            'library' => LibraryPost::query()->published()->exists(),
        ];
    }

    /** @return array{ga: string|null, pixel: string|null}|null */
    private function tracking(Request $request): ?array
    {
        if ($this->context->tenant() === null || ! $request->routeIs('home', 'site.*')) {
            return null;
        }

        $settings = AcademySettings::current();
        if (($settings->ga_measurement_id === null && $settings->meta_pixel_id === null)
            || ! app(Entitlements::class)->allows('marketing_tools')) {
            return null;
        }

        return ['ga' => $settings->ga_measurement_id, 'pixel' => $settings->meta_pixel_id];
    }

    /** @return array<string, string> */
    private function translations(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        return is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
    }
}
