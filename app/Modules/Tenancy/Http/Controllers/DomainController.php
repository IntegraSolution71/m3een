<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Billing\Services\Entitlements;
use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Domains\CustomDomainService;
use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's addresses: its name.m3een.io subdomain and any custom
 * domains (domains.view to see, domains.manage to change).
 */
class DomainController extends Controller
{
    public function __construct(private readonly CustomDomainService $domains) {}

    public function index(): Response
    {
        // Managing implies seeing; the roles matrix grants one or the other.
        abort_unless(Gate::any(['domains.view', 'domains.manage']), 403);

        $rows = TenantDomain::query()->orderByDesc('is_primary')->orderBy('kind', 'desc')->orderBy('created_at')->get();

        return Inertia::render('manage/domains', [
            'domains' => $rows->map(fn (TenantDomain $d) => [
                'id' => $d->id,
                'host' => $d->host,
                'kind' => $d->kind,
                'dns_status' => $d->dns_status,
                'cert_status' => $d->cert_status,
                'is_primary' => $d->is_primary,
                'connected' => $d->verified_at !== null,
                'last_checked_at' => $d->last_checked_at?->toIso8601String(),
                'last_error' => $d->last_error,
                'records' => $d->kind === TenantDomain::KIND_CUSTOM ? $this->domains->instructions($d) : [],
            ])->values(),
            'canManage' => Gate::allows('domains.manage'),
            'maxCustom' => app(Entitlements::class)->limit('custom_domains') ?? (int) config('m3een.domains.max_custom_per_academy'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('domains.manage');

        $request->validate(['host' => ['required', 'string', 'max:253']]);
        $this->domains->add((string) $request->string('host'));

        return back()->with('status', 'domain-added');
    }

    public function check(TenantDomain $domain): RedirectResponse
    {
        $this->authorize('domains.manage');

        $domain = $this->domains->check($domain);

        return back()->with('status', $domain->verified_at !== null ? 'domain-connected' : 'domain-checked');
    }

    public function primary(TenantDomain $domain): RedirectResponse
    {
        $this->authorize('domains.manage');

        $this->domains->makePrimary($domain);

        return back()->with('status', 'domain-primary');
    }

    public function destroy(TenantDomain $domain): RedirectResponse
    {
        $this->authorize('domains.manage');

        $this->domains->remove($domain);

        return back()->with('status', 'domain-removed');
    }
}
