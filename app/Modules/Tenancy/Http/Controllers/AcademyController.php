<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\TenantProvisioner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * app.m3een.io: the list of a person's academies, creating a new academy,
 * and opening one without signing in again.
 */
class AcademyController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('academies/index', [
            'academies' => $user->allMemberships()->map(fn ($m) => [
                'membership_id' => $m->id,
                'membership_status' => $m->status,
                'id' => $m->tenant->id,
                'name' => $m->tenant->name,
                'slug' => $m->tenant->slug,
                'type' => $m->tenant->type,
                'status' => $m->tenant->status,
                'host' => $m->tenant->slug.'.'.config('m3een.root_domain'),
            ])->values(),
            'rootDomain' => config('m3een.root_domain'),
        ]);
    }

    /**
     * Whether an address is free, for the sign-up form. Answers only yes or
     * no (through a SECURITY DEFINER function), and is rate limited.
     */
    public function slugAvailable(Request $request): JsonResponse
    {
        $slug = Str::lower((string) $request->query('slug', ''));

        $valid = (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])$/', $slug)
            && ! in_array($slug, config('m3een.reserved_slugs'), true);

        $taken = $valid && (bool) DB::selectOne('SELECT m3een_slug_taken(?) AS taken', [$slug])->taken;

        return response()->json(['slug' => $slug, 'valid' => $valid, 'available' => $valid && ! $taken]);
    }

    public function store(Request $request, TenantProvisioner $provisioner, PlatformSettings $settings): HttpResponse
    {
        // Platform configuration (admin.m3een.io/settings/platform).
        if (! $settings->get('signups_open')) {
            throw ValidationException::withMessages(['name' => __('New academies cannot be created right now. Please contact M3een support.')]);
        }
        if (! in_array($request->input('type'), (array) $settings->get('signup_types'), true)) {
            throw ValidationException::withMessages(['type' => __('This kind of academy is created by M3een on request. Please contact M3een support.')]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'min:3', 'max:63',
                'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
                Rule::notIn(config('m3een.reserved_slugs')),
            ],
            'type' => ['required', Rule::in([Tenant::TYPE_INDIVIDUAL, Tenant::TYPE_INSTITUTION])],
            'default_locale' => ['nullable', Rule::in(config('m3een.locales'))],
        ]);

        try {
            $tenant = $provisioner->provision($request->user(), [
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'type' => (string) $data['type'],
                'default_locale' => (string) ($data['default_locale'] ?? config('app.locale')),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => __('This address is already taken.')]);
        }

        // Straight into the new academy's branding setup, already signed in.
        return Inertia::location($this->handoffUrl($tenant, $request->user(), '/manage/branding?welcome=1'));
    }

    /**
     * Sends the person to the academy's own host with a one-time sign-in
     * link (valid for a minute), because sessions never cross hosts.
     */
    public function open(Request $request, string $tenantId): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $membership = $user->allMemberships()->firstWhere('tenant_id', $tenantId);
        abort_if($membership === null, 404);

        return Inertia::location($this->handoffUrl($membership->tenant, $user));
    }

    private function handoffUrl(Tenant $tenant, User $user, ?string $next = null): string
    {
        $path = URL::temporarySignedRoute('academy.handoff', now()->addSeconds((int) config('m3een.handoff_ttl_seconds')), array_filter([
            'tenant' => $tenant->id,
            'user' => $user->id,
            'nonce' => Str::random(40),
            'next' => $next,
        ]), absolute: false);

        return $tenant->url($path);
    }
}
