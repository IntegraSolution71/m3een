<?php

namespace App\Modules\Analytics\Services;

use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Analytics for the academy in scope, from its own data: visits, new
 * students, enrollments, sales, completion and exam results, per day and
 * per course, plus how coupons and tracking links performed.
 *
 * Every query names the academy in scope, and row-level security applies
 * again underneath. $branchIds limits course figures to those branches
 * (null = the whole academy). Money figures are only computed when asked.
 */
class AcademyAnalytics
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  list<string>|null  $branchIds
     * @return array<string, int|float|null>
     */
    public function totals(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $views = $this->views($branchIds, $from, $to)->sum('v.views');
        $enrollments = $this->enrollments($branchIds)->whereBetween('e.created_at', [$from, $to]);

        $newStudents = (clone $enrollments)
            ->whereNotExists(fn ($q) => $q->from('enrollments as p')
                ->whereColumn('p.tenant_id', 'e.tenant_id')
                ->whereColumn('p.student_membership_id', 'e.student_membership_id')
                ->whereColumn('p.created_at', '<', 'e.created_at'))
            ->distinct()
            ->count('e.student_membership_id');

        $enrolled = (clone $enrollments)->count();
        $completed = (clone $enrollments)->where(fn ($q) => $q->where('e.status', 'completed')->orWhereNotNull('e.completed_at'))->count();

        $score = $this->attempts($branchIds)->whereBetween('t.submitted_at', [$from, $to])
            ->selectRaw('round(avg(100.0 * t.score / t.max_score), 1) AS avg, count(*) AS n')->first();

        return [
            'visits' => (int) $views,
            'new_students' => $newStudents,
            'enrollments' => $enrolled,
            'conversion' => $views > 0 ? round(100 * $enrolled / $views, 1) : null,
            'completion' => $enrolled > 0 ? round(100 * $completed / $enrolled, 1) : null,
            'exam_attempts' => (int) ($score->n ?? 0),
            'average_score' => $score?->avg !== null ? (float) $score->avg : null,
        ];
    }

    /**
     * Paid orders, money and discounts per currency.
     *
     * @param  list<string>|null  $branchIds
     * @return list<array{currency: string, orders: int, paid: int, refunded: int, discounts: int, net: int}>
     */
    public function sales(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values($this->paidOrders($branchIds, $from, $to)
            ->selectRaw('o.currency, count(*) AS orders, sum(o.paid_minor) AS paid, sum(o.refunded_minor) AS refunded, sum(o.discount_minor) AS discounts')
            ->groupBy('o.currency')
            ->orderBy('o.currency')
            ->get()
            ->map(fn ($r) => [
                'currency' => (string) $r->currency,
                'orders' => (int) $r->orders,
                'paid' => (int) $r->paid,
                'refunded' => (int) $r->refunded,
                'discounts' => (int) $r->discounts,
                'net' => (int) $r->paid - (int) $r->refunded,
            ])->all());
    }

    /**
     * One row per day of the period: visits, enrollments and paid orders.
     *
     * @param  list<string>|null  $branchIds
     * @return list<array{day: string, visits: int, enrollments: int, orders: int}>
     */
    public function daily(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to, bool $withOrders): array
    {
        $days = [];
        for ($d = $from->startOfDay(); $d->lte($to); $d = $d->addDay()) {
            $days[$d->toDateString()] = ['day' => $d->toDateString(), 'visits' => 0, 'enrollments' => 0, 'orders' => 0];
        }

        foreach ($this->views($branchIds, $from, $to)->selectRaw('v.day::text AS d, sum(v.views) AS n')->groupBy('v.day')->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['visits'] = (int) $r->n;
            }
        }

        foreach ($this->enrollments($branchIds)->whereBetween('e.created_at', [$from, $to])
            ->selectRaw('e.created_at::date::text AS d, count(*) AS n')->groupBy('d')->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['enrollments'] = (int) $r->n;
            }
        }

        if ($withOrders) {
            foreach ($this->paidOrders($branchIds, $from, $to)
                ->selectRaw('o.paid_at::date::text AS d, count(*) AS n')->groupBy('d')->get() as $r) {
                if (isset($days[$r->d])) {
                    $days[$r->d]['orders'] = (int) $r->n;
                }
            }
        }

        return array_values($days);
    }

    /**
     * Per course: visits, enrollments, conversion, completion, and (when
     * asked) paid orders and revenue. Courses with no activity are left out.
     *
     * @param  list<string>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    public function courses(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to, bool $withMoney, int $limit = 20): array
    {
        $tenant = $this->context->require()->id;

        $views = DB::table('page_views_daily')->where('tenant_id', $tenant)->where('subject', 'course')
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('subject_id AS course_id, sum(views) AS n')->groupBy('subject_id');

        $enrolled = DB::table('enrollments')->where('tenant_id', $tenant)->whereBetween('created_at', [$from, $to])
            ->selectRaw("course_id, count(*) AS n, count(*) FILTER (WHERE status = 'completed' OR completed_at IS NOT NULL) AS done")
            ->groupBy('course_id');

        $sold = DB::table('order_items as i')
            ->join('orders as o', fn ($j) => $j->on('o.id', '=', 'i.order_id')->on('o.tenant_id', '=', 'i.tenant_id'))
            ->where('i.tenant_id', $tenant)->whereNotNull('i.course_id')->whereNotNull('o.paid_at')->whereBetween('o.paid_at', [$from, $to])
            ->selectRaw('i.course_id, count(*) AS n, sum(o.paid_minor - o.refunded_minor) AS net')
            ->groupBy('i.course_id');

        $rows = $this->filtered(DB::table('courses as c')->where('c.tenant_id', $tenant)->whereNull('c.deleted_at'), 'c.branch_id', $branchIds)
            ->leftJoinSub($views, 'v', 'v.course_id', '=', 'c.id')
            ->leftJoinSub($enrolled, 'en', 'en.course_id', '=', 'c.id')
            ->leftJoinSub($sold, 's', 's.course_id', '=', 'c.id')
            ->where(fn ($q) => $q->whereNotNull('v.n')->orWhereNotNull('en.n')->orWhereNotNull('s.n'))
            ->select('c.id', 'c.title', 'c.currency', 'v.n as visits', 'en.n as enrollments', 'en.done as completed', 's.n as orders', 's.net as revenue')
            ->orderByRaw('coalesce(en.n, 0) DESC, coalesce(v.n, 0) DESC')
            ->limit($limit)
            ->get();

        return array_values($rows->map(function ($r) use ($withMoney) {
            $visits = (int) ($r->visits ?? 0);
            $enrollments = (int) ($r->enrollments ?? 0);

            return [
                'id' => $r->id,
                'title' => $r->title,
                'visits' => $visits,
                'enrollments' => $enrollments,
                'conversion' => $visits > 0 ? round(100 * $enrollments / $visits, 1) : null,
                'completion' => $enrollments > 0 ? round(100 * (int) $r->completed / $enrollments, 1) : null,
                'orders' => $withMoney ? (int) ($r->orders ?? 0) : null,
                'revenue' => $withMoney ? (int) ($r->revenue ?? 0) : null,
                'currency' => $withMoney ? $r->currency : null,
            ];
        })->all());
    }

    /**
     * Coupons with any use: uses, and discount given per currency.
     *
     * @return list<array<string, mixed>>
     */
    public function coupons(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(DB::table('coupon_redemptions as r')
            ->join('coupons as c', fn ($j) => $j->on('c.id', '=', 'r.coupon_id')->on('c.tenant_id', '=', 'r.tenant_id'))
            ->where('r.tenant_id', $this->context->require()->id)
            ->whereBetween('r.created_at', [$from, $to])
            ->selectRaw('c.id, c.code, r.currency, count(*) AS uses, sum(r.discount_minor) AS discount')
            ->groupBy('c.id', 'c.code', 'r.currency')
            ->orderByDesc('uses')
            ->get()
            ->map(fn ($r) => ['id' => $r->id, 'code' => $r->code, 'currency' => $r->currency, 'uses' => (int) $r->uses, 'discount' => (int) $r->discount])
            ->all());
    }

    /**
     * Tracking links: clicks (all time) and the paid orders they brought in
     * the period.
     *
     * @return list<array<string, mixed>>
     */
    public function links(CarbonImmutable $from, CarbonImmutable $to, bool $withMoney): array
    {
        $tenant = $this->context->require()->id;
        $orders = DB::table('orders')->where('tenant_id', $tenant)->whereNotNull('paid_at')->whereBetween('paid_at', [$from, $to])
            ->whereNotNull('marketing_link_id')
            ->selectRaw('marketing_link_id, currency, count(*) AS n, sum(paid_minor - refunded_minor) AS net')
            ->groupBy('marketing_link_id', 'currency');

        return array_values(DB::table('marketing_links as l')->where('l.tenant_id', $tenant)
            ->leftJoinSub($orders, 'o', 'o.marketing_link_id', '=', 'l.id')
            ->select('l.id', 'l.name', 'l.slug', 'l.clicks', 'o.currency', 'o.n as orders', 'o.net as revenue')
            ->orderByDesc('l.clicks')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'clicks' => (int) $r->clicks,
                'orders' => (int) ($r->orders ?? 0),
                'revenue' => $withMoney ? (int) ($r->revenue ?? 0) : null,
                'currency' => $withMoney ? $r->currency : null,
            ])->all());
    }

    /** @param list<string>|null $branchIds */
    private function views(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $query = DB::table('page_views_daily as v')
            ->where('v.tenant_id', $this->context->require()->id)
            ->whereBetween('v.day', [$from->toDateString(), $to->toDateString()]);

        if ($branchIds === null) {
            return $query;
        }

        // A branch sees the visits to its own courses only.
        return $this->filtered(
            $query->where('v.subject', 'course')
                ->join('courses as c', fn ($j) => $j->on('c.id', '=', 'v.subject_id')->on('c.tenant_id', '=', 'v.tenant_id')),
            'c.branch_id',
            $branchIds,
        );
    }

    /** @param list<string>|null $branchIds */
    private function enrollments(?array $branchIds): Builder
    {
        return $this->filtered(
            DB::table('enrollments as e')
                ->join('courses as c', fn ($j) => $j->on('c.id', '=', 'e.course_id')->on('c.tenant_id', '=', 'e.tenant_id'))
                ->where('e.tenant_id', $this->context->require()->id),
            'c.branch_id',
            $branchIds,
        );
    }

    /** @param list<string>|null $branchIds */
    private function attempts(?array $branchIds): Builder
    {
        return $this->filtered(
            DB::table('attempts as t')
                ->join('assessments as x', fn ($j) => $j->on('x.id', '=', 't.assessment_id')->on('x.tenant_id', '=', 't.tenant_id'))
                ->join('courses as c', fn ($j) => $j->on('c.id', '=', 'x.course_id')->on('c.tenant_id', '=', 'x.tenant_id'))
                ->where('t.tenant_id', $this->context->require()->id)
                ->whereNotNull('t.graded_at')
                ->where('t.max_score', '>', 0),
            'c.branch_id',
            $branchIds,
        );
    }

    /** @param list<string>|null $branchIds */
    private function paidOrders(?array $branchIds, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->filtered(
            DB::table('orders as o')->where('o.tenant_id', $this->context->require()->id)->whereNotNull('o.paid_at')->whereBetween('o.paid_at', [$from, $to]),
            'o.branch_id',
            $branchIds,
        );
    }

    /** @param list<string>|null $branchIds */
    private function filtered(Builder $query, string $column, ?array $branchIds): Builder
    {
        return $branchIds === null ? $query : $query->whereIn($column, $branchIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $branchIds);
    }
}
