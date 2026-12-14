<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Platform\Services\AcademyScope;
use App\Modules\Platform\Services\PlatformDirectory;
use App\Modules\Tenancy\Jobs\CheckCustomDomain;
use App\Modules\Tenancy\Models\TenantDomain;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform monitoring on admin.m3een.io: custom domains and certificates,
 * storage and usage against plan limits, and academy payments (totals and
 * gateway health only; no student or order details).
 */
class MonitoringController extends Controller
{
    public function __construct(
        private readonly PlatformDirectory $directory,
        private readonly AcademyScope $academies,
    ) {}

    public function domains(): Response
    {
        abort_unless(Gate::any(['platform.domains.manage', 'platform.usage.view']), 403);

        return Inertia::render('admin/domains', [
            'domains' => array_map(fn ($d) => [
                'id' => $d->id,
                'academyId' => $d->tenant_id,
                'academy' => $d->name,
                'slug' => $d->slug,
                'host' => $d->host,
                'kind' => $d->kind,
                'dnsStatus' => $d->dns_status,
                'certStatus' => $d->cert_status,
                'primary' => (bool) $d->is_primary,
                'verifiedAt' => $d->verified_at,
                'lastCheckedAt' => $d->last_checked_at,
                'lastError' => $d->last_error,
            ], $this->directory->domains()),
            'canManage' => Gate::allows('platform.domains.manage'),
        ]);
    }

    /** Checks a custom domain again now (DNS, then the certificate). */
    public function recheckDomain(string $tenantId, string $domain, AuditLogger $audit): RedirectResponse
    {
        abort_unless(Gate::allows('platform.domains.manage'), 403);

        $this->academies->run($tenantId, function () use ($domain, $audit) {
            $found = TenantDomain::query()->where('kind', 'custom')->findOrFail($domain);
            $audit->record('domains.rechecked_by_staff', $found);
            CheckCustomDomain::dispatch($found->id)->afterCommit();
        });

        return back()->with('status', 'domain-check-queued');
    }

    /**
     * Usage of every academy against its plan, read inside each academy's
     * scope with the same code the academy's own plan page uses.
     */
    public function usage(Request $request): Response
    {
        abort_unless(Gate::allows('platform.usage.view'), 403);
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = 25;
        $all = $this->directory->academies();
        $slice = array_slice($all, ($page - 1) * $perPage, $perPage);

        $rows = array_map(fn ($r) => [
            'id' => $r->tenant_id,
            'name' => $r->name,
            'slug' => $r->slug,
            'plan' => $r->plan_code,
            'status' => $r->status,
            'usage' => $this->academies->run($r->tenant_id, fn () => collect(app(Entitlements::class)->summary())
                ->where('type', 'limit')->values()->all()),
        ], $slice);

        return Inertia::render('admin/usage', [
            'academies' => $rows,
            'page' => $page,
            'pages' => max(1, (int) ceil(count($all) / $perPage)),
            'keys' => collect(self::entitlements())->filter(fn ($d) => $d['type'] === 'limit')->map(fn ($d) => ['en' => $d['en'], 'ar' => $d['ar'], 'unit' => $d['unit'] ?? null])->all(),
        ]);
    }

    public function payments(Request $request): Response
    {
        abort_unless(Gate::any(['platform.payments.monitor', 'platform.payments.view']), 403);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : CarbonImmutable::now()->startOfMonth();
        $to = (isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::now())->addDay()->startOfDay();

        $totals = array_map(fn ($r) => [
            'academyId' => $r->tenant_id,
            'academy' => $r->name,
            'slug' => $r->slug,
            'provider' => $r->provider === '' ? null : $r->provider,
            'currency' => $r->currency,
            'orders' => (int) $r->orders,
            'paid' => (int) $r->paid_orders,
            'failed' => (int) $r->failed_orders,
            'paidMinor' => (int) $r->paid_minor,
            'refundedMinor' => (int) $r->refunded_minor,
        ], $this->directory->paymentTotals($from, $to));

        return Inertia::render('admin/payments', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->subDay()->toDateString()],
            'totals' => $totals,
            'byProvider' => collect($totals)->groupBy(fn ($r) => ($r['provider'] ?? '—').'|'.$r['currency'])
                ->map(fn ($rows, $key) => [
                    'provider' => explode('|', $key)[0],
                    'currency' => explode('|', $key)[1],
                    'orders' => $rows->sum('orders'),
                    'paid' => $rows->sum('paid'),
                    'failed' => $rows->sum('failed'),
                    'paidMinor' => $rows->sum('paidMinor'),
                    'refundedMinor' => $rows->sum('refundedMinor'),
                ])->values(),
            'gateways' => array_map(fn ($g) => [
                'academyId' => $g->tenant_id,
                'academy' => $g->name,
                'slug' => $g->slug,
                'provider' => $g->provider,
                'mode' => $g->mode,
                'status' => $g->status,
                'enabled' => (bool) $g->is_enabled,
                'lastError' => $g->last_error,
                'verifiedAt' => $g->verified_at,
                'failedWebhooks' => (int) $g->failed_webhooks,
                'openIssues' => (int) $g->open_issues,
            ], $this->directory->gatewayHealth()),
        ]);
    }

    /**
     * The entitlement catalogue (config/m3een/entitlements.php).
     *
     * @return array<string, array{type: string, en: string, ar: string, unit?: string}>
     */
    private static function entitlements(): array
    {
        return config('m3een.entitlements');
    }
}
