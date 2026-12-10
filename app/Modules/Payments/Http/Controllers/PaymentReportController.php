<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\ReconciliationIssue;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Models\WebhookEvent;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Payments\Services\OrderPresenter;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The academy's payment reports, from its own ledger only: sales, gateway
 * fees, refunds, optional commission and net, per currency, gateway and
 * course; refund requests waiting for a decision; reconciliation issues;
 * and a CSV export of the ledger. Bedaya's subscription revenue is never
 * part of these numbers.
 */
class PaymentReportController extends Controller
{
    public function __construct(private readonly OrderAccess $access) {}

    public function index(Request $request): Response
    {
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->canSeeReports($me), 403);
        [$from, $to] = $this->period($request);

        $ledger = LedgerEntry::query()->whereBetween('occurred_at', [$from, $to]);

        $totals = (clone $ledger)->toBase()
            ->select('currency', 'entry_type', DB::raw('SUM(amount_minor) AS total'), DB::raw('COUNT(*) AS entries'))
            ->groupBy('currency', 'entry_type')
            ->get()
            ->groupBy('currency')
            ->map(function ($rows, $currency) {
                $by = $rows->mapWithKeys(fn ($r) => [$r->entry_type => (int) $r->total]);

                return [
                    'currency' => $currency,
                    'sales' => $by['sale'] ?? 0,
                    'fees' => $by['gateway_fee'] ?? 0,
                    'refunds' => $by['refund'] ?? 0,
                    'commission' => $by['commission'] ?? 0,
                    'adjustments' => $by['adjustment'] ?? 0,
                    'net' => $by->sum(),
                ];
            })->values();

        $byProvider = (clone $ledger)->toBase()
            ->select('provider', 'currency', DB::raw('SUM(amount_minor) AS net'), DB::raw("SUM(CASE WHEN entry_type = 'sale' THEN amount_minor ELSE 0 END) AS sales"))
            ->groupBy('provider', 'currency')
            ->orderBy('provider')
            ->get()
            ->map(fn ($r) => ['provider' => $r->provider, 'currency' => $r->currency, 'sales' => (int) $r->sales, 'net' => (int) $r->net]);

        $byItem = DB::table('order_items as i')
            ->join('orders as o', fn ($j) => $j->on('o.id', '=', 'i.order_id')->on('o.tenant_id', '=', 'i.tenant_id'))
            ->where('o.tenant_id', app(TenantContext::class)->id())
            ->whereNotNull('o.paid_at')
            ->whereBetween('o.paid_at', [$from, $to])
            ->select('i.title', 'i.item_type', 'o.currency', DB::raw('COUNT(*) AS sold'), DB::raw('SUM(i.total_minor) AS sales'), DB::raw('SUM(o.refunded_minor) AS refunded'))
            ->groupBy('i.title', 'i.item_type', 'o.currency')
            ->orderByDesc('sales')
            ->limit(20)
            ->get()
            ->map(fn ($r) => ['title' => $r->title, 'type' => $r->item_type, 'currency' => $r->currency, 'sold' => (int) $r->sold, 'sales' => (int) $r->sales, 'refunded' => (int) $r->refunded]);

        $statuses = Order::query()->whereBetween('created_at', [$from, $to])
            ->select('status', DB::raw('COUNT(*) AS n'))->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n);

        return Inertia::render('manage/payments/reports', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => $totals,
            'byProvider' => $byProvider,
            'byItem' => $byItem,
            'statuses' => (object) $statuses->all(),
            'refundRequests' => Refund::query()->where('status', Refund::REQUESTED)->with('order.items')->oldest()->limit(50)->get()
                ->map(fn (Refund $r) => [...OrderPresenter::refund($r), 'order' => ['id' => $r->order->id, 'number' => $r->order->number, 'title' => OrderPresenter::summary($r->order)['title']]])->values(),
            'issues' => ReconciliationIssue::query()->whereNull('resolved_at')->with('order:id,number')->latest('detected_at')->limit(100)->get()
                ->map(fn (ReconciliationIssue $i) => [
                    ...$i->only(['id', 'kind', 'expected', 'actual', 'gateway_ref']),
                    'detected_at' => $i->detected_at->toIso8601String(),
                    'order' => ['id' => $i->order->id, 'number' => $i->order->number],
                ])->values(),
            'failedEvents' => WebhookEvent::query()->where('status', 'failed')->count(),
            'canExport' => $this->access->canExport($me) && app(Entitlements::class)->allows('advanced_reports'),
        ]);
    }

    /** The ledger for the period as CSV (exports.financial). */
    public function export(Request $request): StreamedResponse
    {
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->canExport($me), 403);
        app(Entitlements::class)->ensureFeature('advanced_reports');
        [$from, $to] = $this->period($request);

        $rows = LedgerEntry::query()
            ->whereBetween('occurred_at', [$from, $to])
            ->leftJoin('orders', fn ($j) => $j->on('orders.id', '=', 'academy_ledger_entries.order_id')->on('orders.tenant_id', '=', 'academy_ledger_entries.tenant_id'))
            ->orderBy('academy_ledger_entries.occurred_at')
            ->get(['academy_ledger_entries.*', 'orders.number as order_number']);

        app(AuditLogger::class)->record('payments.ledger_exported', 'academy_ledger_entries', after: ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'rows' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheet apps read Arabic titles.
            fputcsv($out, ['occurred_at', 'entry_type', 'order', 'provider', 'amount', 'currency', 'memo'], escape: '');
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->occurred_at->toIso8601String(),
                    $row->entry_type,
                    $row->getAttribute('order_number'),
                    $row->provider,
                    number_format($row->amount_minor / 100, 2, '.', ''),
                    $row->currency,
                    // Keep spreadsheet formulas out of exported text.
                    preg_replace('/^[=+\-@]/', "'$0", (string) $row->memo),
                ], escape: '');
            }
            fclose($out);
        }, 'ledger-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : CarbonImmutable::now()->startOfMonth();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : CarbonImmutable::now()->endOfDay();

        return [$from, $to->min($from->addYears(2)->endOfDay())];
    }
}
