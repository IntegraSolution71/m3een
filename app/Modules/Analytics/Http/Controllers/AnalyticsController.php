<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\AcademyAnalytics;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /manage/analytics on an academy's host (reports.view, scope all or
 * branch). Branch managers see their branches' courses only; money is
 * shown only to finance staff (as the payment reports); coupons and links
 * only to those who see the whole academy. The daily CSV needs the
 * advanced reports feature.
 */
class AnalyticsController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly AcademyAnalytics $analytics,
    ) {}

    public function index(Request $request, OrderAccess $orders): Response
    {
        [$me, $branchIds] = $this->viewer($request);
        [$from, $to] = $this->period($request);
        $money = $orders->canSeeReports($me);
        $wholeAcademy = $branchIds === null;

        return Inertia::render('manage/analytics', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'scope' => $wholeAcademy ? 'academy' : 'branches',
            'totals' => $this->analytics->totals($branchIds, $from, $to),
            'sales' => $money ? $this->analytics->sales($branchIds, $from, $to) : null,
            'daily' => $this->analytics->daily($branchIds, $from, $to, $money),
            'courses' => $this->analytics->courses($branchIds, $from, $to, $money),
            'coupons' => $wholeAcademy ? $this->analytics->coupons($from, $to) : null,
            'links' => $wholeAcademy ? $this->analytics->links($from, $to, $money) : null,
            'canExport' => app(Entitlements::class)->allows('advanced_reports') && $this->authorizer->allows($me, 'exports.run'),
        ]);
    }

    /** The daily figures as CSV. */
    public function export(Request $request, OrderAccess $orders, AuditLogger $audit): StreamedResponse
    {
        [$me, $branchIds] = $this->viewer($request);
        abort_unless($this->authorizer->allows($me, 'exports.run'), 403);
        app(Entitlements::class)->ensureFeature('advanced_reports');
        [$from, $to] = $this->period($request);
        $money = $orders->canSeeReports($me);

        $rows = $this->analytics->daily($branchIds, $from, $to, $money);
        $audit->record('analytics.exported', 'analytics', after: ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return response()->streamDownload(function () use ($rows, $money) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, $money ? ['day', 'visits', 'enrollments', 'paid_orders'] : ['day', 'visits', 'enrollments'], escape: '');
            foreach ($rows as $r) {
                fputcsv($out, $money ? [$r['day'], $r['visits'], $r['enrollments'], $r['orders']] : [$r['day'], $r['visits'], $r['enrollments']], escape: '');
            }
            fclose($out);
        }, 'analytics-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Membership, 1: list<string>|null} */
    private function viewer(Request $request): array
    {
        $me = $this->context->membershipFor($request->user()->id) ?? abort(403);
        $branchIds = $this->authorizer->branchIds($me, 'reports.view');
        abort_if($branchIds === [], 403);

        return [$me, $branchIds];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : CarbonImmutable::now()->endOfDay();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : $to->subDays(29)->startOfDay();

        // At most a year per view: one row per day is drawn.
        return [$from, $to->min($from->addDays(365)->endOfDay())];
    }
}
