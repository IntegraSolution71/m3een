<?php

namespace App\Modules\Platform\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cross-academy reads for the Super Admin console. Each goes through a
 * SECURITY DEFINER function (see the phase 7 migration) that returns
 * metadata, counts or totals: the app itself never reads across academies.
 */
class PlatformDirectory
{
    /** @return list<\stdClass> */
    public function academies(): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_tenant_directory()'));
    }

    public function academy(string $tenantId): ?\stdClass
    {
        return collect($this->academies())->firstWhere('tenant_id', $tenantId);
    }

    /** @return list<\stdClass> */
    public function domains(): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_domains()'));
    }

    /** @return list<\stdClass> */
    public function paymentTotals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_payment_totals(?, ?)', [$from, $to]));
    }

    /** @return list<\stdClass> */
    public function gatewayHealth(): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_gateway_health()'));
    }

    /** @return list<\stdClass> */
    public function tickets(): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_ticket_queue()'));
    }

    /** @return list<\stdClass> */
    public function supportGrants(): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_support_grants()'));
    }

    /** @return list<\stdClass> */
    public function auditEvents(CarbonImmutable $from, CarbonImmutable $to, ?string $action, int $limit = 200): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_audit_events(?, ?, ?, ?)', [$from, $to, $action, $limit]));
    }

    /** @return list<\stdClass> */
    public function authFailures(CarbonImmutable $since): array
    {
        return array_values(DB::select('SELECT * FROM m3een_platform_auth_failures(?)', [$since]));
    }
}
