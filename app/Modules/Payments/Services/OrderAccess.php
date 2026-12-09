<?php

namespace App\Modules\Payments\Services;

use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see and act on orders, from the roles matrix:
 *   orders.view / orders.manage   all, branch (staff) or self (students)
 *   refunds.request               all, branch or self
 *   refunds.approve               all (owner, accountant)
 *   reports.financial             all (accountant); the owner reads reports through orders.manage
 */
class OrderAccess
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly TenantContext $context,
    ) {}

    public function me(?string $userId): ?Membership
    {
        return $this->context->membershipFor($userId);
    }

    public function canView(?Membership $me, Order $order): bool
    {
        return $this->authorizer->allows($me, 'orders.view', $order->scope())
            || $this->authorizer->allows($me, 'orders.manage', $order->scope());
    }

    public function canManage(?Membership $me, Order $order): bool
    {
        return $this->authorizer->allows($me, 'orders.manage', $order->scope());
    }

    /** Staff who see more than their own orders. */
    public function isStaff(?Membership $me): bool
    {
        return $me !== null && ($this->authorizer->branchIds($me, 'orders.view') !== [] || $this->authorizer->branchIds($me, 'orders.manage') !== []);
    }

    /**
     * Narrows a staff order list to what the member may see.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeStaffList(Builder $query, Membership $me): Builder
    {
        $view = $this->authorizer->branchIds($me, 'orders.view');
        $manage = $this->authorizer->branchIds($me, 'orders.manage');

        if ($view === null || $manage === null) {
            return $query;
        }

        $branches = array_values(array_unique([...$view, ...$manage]));

        return $branches === [] ? $query->whereRaw('false') : $query->whereIn('branch_id', $branches);
    }

    public function canRequestRefund(?Membership $me, Order $order): bool
    {
        return $this->authorizer->allows($me, 'refunds.request', $order->scope());
    }

    public function canApproveRefund(?Membership $me, Order $order): bool
    {
        return $this->authorizer->allows($me, 'refunds.approve', $order->scope());
    }

    public function canSeeReports(?Membership $me): bool
    {
        return $this->authorizer->allowsEverywhere($me, 'reports.financial') || $this->authorizer->allowsEverywhere($me, 'orders.manage');
    }

    public function canExport(?Membership $me): bool
    {
        return $this->authorizer->allowsEverywhere($me, 'exports.financial') || $this->authorizer->allowsEverywhere($me, 'orders.manage');
    }
}
