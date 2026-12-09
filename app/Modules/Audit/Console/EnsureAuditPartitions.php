<?php

namespace App\Modules\Audit\Console;

use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Creates the monthly audit_logs partitions ahead of time. Runs on every
 * deployment with the migrator connection (the app role cannot create
 * tables). Rows outside the window still land in the default partition.
 */
#[AsCommand(name: 'm3een:audit-partitions')]
class EnsureAuditPartitions extends Command
{
    protected $signature = 'm3een:audit-partitions {--months=12 : How many months ahead} {--database=migrator}';

    protected $description = 'Create monthly audit log partitions ahead of time';

    public function handle(): int
    {
        $connection = DB::connection((string) $this->option('database'));

        for ($i = 0; $i <= (int) $this->option('months'); $i++) {
            $month = now()->startOfMonth()->addMonths($i)->toDateString();
            $name = $connection->selectOne('SELECT m3een_audit_logs_partition(?::date) AS name', [$month])->name;
            $this->line("  {$name}");
        }

        $this->info('Audit log partitions are in place.');

        return self::SUCCESS;
    }
}
