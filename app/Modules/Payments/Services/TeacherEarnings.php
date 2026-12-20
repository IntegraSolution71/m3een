<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the academy owes each teacher from course sales, by the share set
 * on each course's teachers (course_instructors.revenue_share_percent).
 *
 * Basis per course sold: the money the academy kept for that order line,
 * that is the order's paid amount less refunds, split across the order's
 * lines by their price (so coupons and refunds lower it), before gateway
 * fees. Orders count in the period they were paid. Bundles and memberships
 * are not split between teachers. Amounts are in minor units, rounded down
 * per order line; M3een moves no money, this is a report.
 */
class TeacherEarnings
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @return list<array{membership_id: string, course_id: string, course: string, currency: string, percent: float, sold: int, basis: int, earned: int}>
     */
    public function lines(CarbonImmutable $from, CarbonImmutable $to, ?string $membershipId = null): array
    {
        $rows = DB::table('order_items as i')
            ->join('orders as o', fn ($j) => $j->on('o.id', '=', 'i.order_id')->on('o.tenant_id', '=', 'i.tenant_id'))
            ->join('course_instructors as ci', fn ($j) => $j->on('ci.course_id', '=', 'i.course_id')->on('ci.tenant_id', '=', 'i.tenant_id'))
            ->join('courses as c', fn ($j) => $j->on('c.id', '=', 'i.course_id')->on('c.tenant_id', '=', 'i.tenant_id'))
            ->where('i.tenant_id', $this->context->id())
            ->where('i.item_type', 'course')
            ->whereNotNull('ci.revenue_share_percent')
            ->whereIn('o.status', [Order::PAID, Order::PARTIALLY_REFUNDED, Order::REFUNDED])
            ->whereNotNull('o.paid_at')
            ->whereBetween('o.paid_at', [$from, $to])
            ->when($membershipId !== null, fn ($q) => $q->where('ci.membership_id', $membershipId))
            ->select([
                'ci.membership_id', 'i.course_id', 'c.title', 'o.currency', 'ci.revenue_share_percent',
                'i.total_minor as line_total', 'o.subtotal_minor', 'o.paid_minor', 'o.refunded_minor',
            ])
            ->get();

        $lines = [];
        foreach ($rows as $r) {
            $kept = max(0, (int) $r->paid_minor - (int) $r->refunded_minor);
            $basis = (int) $r->subtotal_minor > 0
                ? intdiv($kept * (int) $r->line_total, (int) $r->subtotal_minor)
                : 0;
            $percent = (float) $r->revenue_share_percent;
            $key = $r->membership_id.'|'.$r->course_id.'|'.$r->currency;

            $lines[$key] ??= [
                'membership_id' => (string) $r->membership_id,
                'course_id' => (string) $r->course_id,
                'course' => (string) $r->title,
                'currency' => (string) $r->currency,
                'percent' => $percent,
                'sold' => 0,
                'basis' => 0,
                'earned' => 0,
            ];
            $lines[$key]['sold']++;
            $lines[$key]['basis'] += $basis;
            // Percent has two decimals: work in hundredths to stay exact.
            $lines[$key]['earned'] += intdiv($basis * (int) round($percent * 100), 10000);
        }

        return array_values($lines);
    }
}
