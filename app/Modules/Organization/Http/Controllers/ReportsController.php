<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Services\InstitutionReports;
use App\Modules\Payments\Models\ReconciliationIssue;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Models\WebhookEvent;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Institutional reports and financial administration on an academy's host.
 *
 * /manage/reports (reports.view, scope all or branch): learning figures per
 * branch; branch managers see only their branches.
 * /manage/finance (financial reports, as the payment reports page): money
 * per branch and per month, with what is waiting (refunds, issues), and a
 * CSV export (exports.financial, advanced reports on the plan).
 */
class ReportsController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly InstitutionReports $reports,
    ) {}

    public function index(Request $request, OrderAccess $orders): Response
    {
        $me = $this->context->membershipFor($request->user()->id);
        $branchIds = $this->authorizer->branchIds($me ?? abort(403), 'reports.view');
        abort_if($branchIds === [], 403);
        [$from, $to] = $this->period($request);

        $financial = $orders->canSeeReports($me);

        return Inertia::render('manage/reports', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'branches' => $this->branchList($branchIds),
            'rows' => (object) $this->reports->learning($branchIds, $from, $to),
            'revenue' => $financial ? $this->reports->revenue($branchIds, $from, $to) : null,
        ]);
    }

    public function finance(Request $request, OrderAccess $orders): Response
    {
        $me = $this->financeMember($request, $orders);
        [$from, $to] = $this->period($request);

        return Inertia::render('manage/finance', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'branches' => $this->branchList(null),
            'byBranch' => $this->reports->revenue(null, $from, $to),
            'byMonth' => $this->reports->ledgerByMonth($from, $to),
            'waiting' => [
                'refunds' => Refund::query()->where('status', Refund::REQUESTED)->count(),
                'issues' => ReconciliationIssue::query()->whereNull('resolved_at')->count(),
                'failedEvents' => WebhookEvent::query()->where('status', 'failed')->count(),
            ],
            'canExport' => $orders->canExport($me) && app(Entitlements::class)->allows('advanced_reports'),
        ]);
    }

    /** Paid orders per branch for the period, as CSV. */
    public function export(Request $request, OrderAccess $orders, AuditLogger $audit): StreamedResponse
    {
        $me = $this->financeMember($request, $orders);
        abort_unless($orders->canExport($me), 403);
        app(Entitlements::class)->ensureFeature('advanced_reports');
        [$from, $to] = $this->period($request);

        $names = collect($this->branchList(null))->pluck('name', 'id');
        $rows = $this->reports->revenue(null, $from, $to);
        $audit->record('reports.finance_exported', 'orders', after: ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'rows' => count($rows)]);
        $locale = app()->getLocale();

        return response()->streamDownload(function () use ($rows, $names, $locale) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['branch', 'currency', 'orders', 'paid', 'refunded', 'net'], escape: '');
            foreach ($rows as $r) {
                $name = $r['branch_id'] === InstitutionReports::NO_BRANCH ? '-' : ($names[$r['branch_id']][$locale] ?? $names[$r['branch_id']]['en'] ?? $names[$r['branch_id']]['ar'] ?? $r['branch_id']);
                fputcsv($out, [
                    preg_replace('/^[=+\-@]/', "'$0", (string) $name),
                    $r['currency'],
                    $r['orders'],
                    number_format($r['paid'] / 100, 2, '.', ''),
                    number_format($r['refunded'] / 100, 2, '.', ''),
                    number_format($r['net'] / 100, 2, '.', ''),
                ], escape: '');
            }
            fclose($out);
        }, 'finance-by-branch-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function financeMember(Request $request, OrderAccess $orders): Membership
    {
        $me = $orders->me($request->user()->id);
        abort_unless($orders->canSeeReports($me), 403);

        return $me;
    }

    /**
     * @param  list<string>|null  $branchIds
     * @return list<array{id: string, name: array<string, string>}>
     */
    private function branchList(?array $branchIds): array
    {
        return array_values(Branch::query()->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))->orderBy('created_at')->get(['id', 'name'])
            ->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name])->all());
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : CarbonImmutable::now()->startOfMonth()->subMonths(2);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : CarbonImmutable::now()->endOfDay();

        return [$from, $to->min($from->addYears(2)->endOfDay())];
    }
}
