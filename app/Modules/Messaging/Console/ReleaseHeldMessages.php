<?php

namespace App\Modules\Messaging\Console;

use App\Modules\Messaging\Jobs\SendMessage;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled every five minutes: sends the SMS held for quiet hours whose
 * time has come. The list comes from a SECURITY DEFINER function (ids
 * only); each message is sent inside its own academy's scope.
 */
class ReleaseHeldMessages extends Command
{
    protected $signature = 'm3een:messages-release';

    protected $description = 'Send SMS messages held for marketing quiet hours';

    public function handle(DatabaseScope $scope): int
    {
        $rows = DB::select('SELECT id, tenant_id FROM m3een_due_message_deliveries(500, ?)', [now()]);

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            $scope->run($tenant, function () use ($row) {
                // Claimed once: a second run finds nothing to release.
                $claimed = MessageDelivery::query()->whereKey($row->id)
                    ->where('status', MessageDelivery::QUEUED)
                    ->where('not_before', '<=', now())
                    ->update(['not_before' => null]);

                if ($claimed === 1) {
                    SendMessage::dispatch($row->id);
                }
            });
        }

        $this->info(count($rows).' held message(s) released.');

        return self::SUCCESS;
    }
}
