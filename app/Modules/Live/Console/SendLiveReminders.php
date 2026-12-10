<?php

namespace App\Modules\Live\Console;

use App\Modules\Live\Jobs\SendLiveReminder;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled every five minutes: queues a reminder for each live session
 * starting within the hour that has not had one. The list comes from a
 * SECURITY DEFINER function returning ids only; each reminder is then
 * sent inside its own academy's scope.
 */
class SendLiveReminders extends Command
{
    protected $signature = 'm3een:live-reminders';

    protected $description = 'Remind invited students of live sessions starting within the hour';

    public function handle(DatabaseScope $scope): int
    {
        $rows = DB::select('SELECT tenant_id, live_session_id FROM m3een_live_sessions_due_for_reminder()');

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            $scope->run($tenant, fn () => SendLiveReminder::dispatch($row->live_session_id));
        }

        $this->info(count($rows).' live session reminder(s) queued.');

        return self::SUCCESS;
    }
}
