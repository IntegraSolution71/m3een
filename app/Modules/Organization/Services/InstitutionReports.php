<?php

namespace App\Modules\Organization\Services;

use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Per-branch figures for the academy in scope. Every query is filtered by
 * the academy in scope, and row-level security applies again underneath.
 * The key '' stands for records that belong to no branch.
 */
class InstitutionReports
{
    public const string NO_BRANCH = '';

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  list<string>|null  $branchIds  null = every branch and the academy-wide records
     * @return array<string, array<string, int|float|null>>
     */
    public function learning(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tenant = $this->context->require()->id;
        $rows = [];

        $put = function (string $metric, $result) use (&$rows) {
            foreach ($result as $r) {
                $rows[(string) ($r->branch_id ?? self::NO_BRANCH)][$metric] = is_numeric($r->value) ? $r->value + 0 : null;
            }
        };

        $put('staff', $this->filtered(DB::table('membership_roles')->where('tenant_id', $tenant)->whereNotNull('branch_id'), 'branch_id', $branchIds)
            ->selectRaw('branch_id, count(DISTINCT membership_id) AS value')->groupBy('branch_id')->get());

        $courses = fn () => $this->filtered(DB::table('courses')->where('tenant_id', $tenant)->whereNull('deleted_at'), 'branch_id', $branchIds);
        $put('courses', $courses()->selectRaw('branch_id, count(*) AS value')->groupBy('branch_id')->get());
        $put('published', $courses()->where('status', 'published')->selectRaw('branch_id, count(*) AS value')->groupBy('branch_id')->get());

        $enrollments = fn () => $this->filtered(
            DB::table('enrollments as e')->join('courses as c', fn ($j) => $j->on('c.id', '=', 'e.course_id')->on('c.tenant_id', '=', 'e.tenant_id'))
                ->where('e.tenant_id', $tenant),
            'c.branch_id',
            $branchIds,
        );
        $put('students', $enrollments()->where('e.status', 'active')->selectRaw('c.branch_id, count(DISTINCT e.student_membership_id) AS value')->groupBy('c.branch_id')->get());
        $put('enrollments', $enrollments()->whereBetween('e.created_at', [$from, $to])->selectRaw('c.branch_id, count(*) AS value')->groupBy('c.branch_id')->get());
        $put('completion', $enrollments()->whereBetween('e.created_at', [$from, $to])
            ->selectRaw("c.branch_id, round(100.0 * count(*) FILTER (WHERE e.status = 'completed' OR e.completed_at IS NOT NULL) / nullif(count(*), 0), 1) AS value")
            ->groupBy('c.branch_id')->get());

        $put('attendance', $this->filtered(
            DB::table('attendance_records as a')
                ->join('class_sessions as s', fn ($j) => $j->on('s.id', '=', 'a.class_session_id')->on('s.tenant_id', '=', 'a.tenant_id'))
                ->join('class_groups as g', fn ($j) => $j->on('g.id', '=', 's.class_group_id')->on('g.tenant_id', '=', 's.tenant_id'))
                ->where('a.tenant_id', $tenant)
                ->whereBetween('s.starts_at', [$from, $to]),
            'g.branch_id',
            $branchIds,
        )->selectRaw("g.branch_id, round(100.0 * count(*) FILTER (WHERE a.status IN ('present', 'late')) / nullif(count(*), 0), 1) AS value")->groupBy('g.branch_id')->get());

        $put('average_score', $this->filtered(
            DB::table('attempts as t')
                ->join('assessments as x', fn ($j) => $j->on('x.id', '=', 't.assessment_id')->on('x.tenant_id', '=', 't.tenant_id'))
                ->join('courses as c', fn ($j) => $j->on('c.id', '=', 'x.course_id')->on('c.tenant_id', '=', 'x.tenant_id'))
                ->where('t.tenant_id', $tenant)
                ->whereNotNull('t.graded_at')
                ->where('t.max_score', '>', 0)
                ->whereBetween('t.submitted_at', [$from, $to]),
            'c.branch_id',
            $branchIds,
        )->selectRaw('c.branch_id, round(avg(100.0 * t.score / t.max_score), 1) AS value')->groupBy('c.branch_id')->get());

        return $rows;
    }

    /**
     * Paid orders per branch and currency in the period, from the academy's
     * own orders. Bedaya's subscription money is never part of this.
     *
     * @param  list<string>|null  $branchIds
     * @return list<array{branch_id: string, currency: string, orders: int, paid: int, refunded: int, net: int}>
     */
    public function revenue(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values($this->filtered(DB::table('orders')->where('tenant_id', $this->context->require()->id)->whereNotNull('paid_at')->whereBetween('paid_at', [$from, $to]), 'branch_id', $branchIds)
            ->selectRaw('branch_id, currency, count(*) AS orders, sum(paid_minor) AS paid, sum(refunded_minor) AS refunded')
            ->groupBy('branch_id', 'currency')
            ->orderBy('currency')
            ->get()
            ->map(fn ($r) => [
                'branch_id' => (string) ($r->branch_id ?? self::NO_BRANCH),
                'currency' => (string) $r->currency,
                'orders' => (int) $r->orders,
                'paid' => (int) $r->paid,
                'refunded' => (int) $r->refunded,
                'net' => (int) $r->paid - (int) $r->refunded,
            ])->all());
    }

    /**
     * The academy ledger per month and currency: sales, fees, refunds, net.
     *
     * @return list<array<string, int|string>>
     */
    public function ledgerByMonth(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(DB::table('academy_ledger_entries')
            ->where('tenant_id', $this->context->require()->id)
            ->whereBetween('occurred_at', [$from, $to])
            ->selectRaw("to_char(date_trunc('month', occurred_at), 'YYYY-MM') AS month, currency, entry_type, sum(amount_minor) AS total")
            ->groupBy('month', 'currency', 'entry_type')
            ->orderBy('month')
            ->get()
            ->groupBy(fn ($r) => $r->month.'|'.$r->currency)
            ->map(function ($rows, $key) {
                $by = $rows->mapWithKeys(fn ($r) => [$r->entry_type => (int) $r->total]);
                [$month, $currency] = explode('|', $key);

                return [
                    'month' => $month,
                    'currency' => $currency,
                    'sales' => $by['sale'] ?? 0,
                    'fees' => $by['gateway_fee'] ?? 0,
                    'refunds' => $by['refund'] ?? 0,
                    'commission' => $by['commission'] ?? 0,
                    'adjustments' => $by['adjustment'] ?? 0,
                    'net' => (int) $by->sum(),
                ];
            })->all());
    }

    /** @param list<string>|null $branchIds */
    private function filtered(Builder $query, string $column, ?array $branchIds): Builder
    {
        return $branchIds === null ? $query : $query->whereIn($column, $branchIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $branchIds);
    }
}
