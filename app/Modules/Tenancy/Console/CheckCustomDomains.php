<?php

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Jobs\CheckCustomDomain;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled every five minutes: queues a check for each custom domain that
 * is not live yet. The list comes from a SECURITY DEFINER function that
 * returns ids only; each check then runs in its own academy's scope.
 */
class CheckCustomDomains extends Command
{
    protected $signature = 'm3een:domains-check';

    protected $description = 'Check DNS and certificates of custom domains that are not connected yet';

    public function handle(DatabaseScope $scope): int
    {
        $rows = DB::select('SELECT tenant_id, domain_id FROM m3een_domains_due_for_check()');

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            $scope->run($tenant, fn () => CheckCustomDomain::dispatch($row->domain_id));
        }

        $this->info(count($rows).' custom domain(s) queued for checking.');

        return self::SUCCESS;
    }
}
