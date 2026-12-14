<?php

namespace App\Modules\Integrations\Console;

use App\Modules\Integrations\Jobs\DeliverWebhook;
use App\Modules\Integrations\Models\WebhookDelivery;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled every minute: sends again the webhook deliveries whose next
 * try is due. Ids come from a SECURITY DEFINER function; each delivery is
 * claimed and sent inside its own academy's scope.
 */
class RetryWebhooks extends Command
{
    protected $signature = 'm3een:webhooks-retry';

    protected $description = 'Retry outgoing webhook deliveries that are due';

    public function handle(DatabaseScope $scope): int
    {
        $rows = DB::select('SELECT id, tenant_id FROM m3een_due_webhook_deliveries(500, ?)', [now()]);
        $sent = 0;

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            $scope->run($tenant, function () use ($row, &$sent) {
                $claimed = WebhookDelivery::query()->whereKey($row->id)
                    ->where('status', WebhookDelivery::PENDING)
                    ->where('next_attempt_at', '<=', now())
                    ->update(['next_attempt_at' => null]);

                if ($claimed === 1) {
                    DeliverWebhook::dispatch($row->id);
                    $sent++;
                }
            });
        }

        $this->info($sent.' webhook delivery(ies) retried.');

        return self::SUCCESS;
    }
}
