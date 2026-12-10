<?php

namespace App\Modules\Billing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bedaya's M3een revenue, read from its own ledger only (through a
 * SECURITY DEFINER function returning totals). Academy sales are never in
 * these numbers.
 */
class RevenueController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(Gate::any(['platform.billing.view', 'platform.billing.manage']), 403);

        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : now()->startOfYear();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : now()->endOfDay();

        $rows = DB::select('SELECT * FROM m3een_platform_revenue(?, ?)', [$from->toIso8601String(), $to->toIso8601String()]);

        return Inertia::render('admin/billing/revenue', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'rows' => array_map(fn ($r) => [
                'month' => $r->month,
                'currency' => $r->currency,
                'revenueType' => $r->revenue_type,
                'entryType' => $r->entry_type,
                'amount' => (int) $r->amount_minor,
                'academies' => (int) $r->academies,
            ], $rows),
        ]);
    }
}
