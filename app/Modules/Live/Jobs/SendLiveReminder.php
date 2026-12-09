<?php

namespace App\Modules\Live\Jobs;

use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Tenancy\Jobs\TenantJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Reminds one session's invited students, once. The row is locked and
 * marked first, so two runs at the same moment send one reminder.
 */
class SendLiveReminder implements ShouldQueue
{
    use Queueable, TenantJob;

    public function __construct(public string $liveSessionId)
    {
        $this->captureTenant();
    }

    public function handle(LiveSessionService $sessions): void
    {
        DB::transaction(function () use ($sessions) {
            $session = LiveSession::query()->whereKey($this->liveSessionId)->lockForUpdate()->first();

            if ($session === null || $session->status !== 'scheduled' || $session->reminder_sent_at !== null) {
                return;
            }

            $session->forceFill(['reminder_sent_at' => now()])->save();
            $sessions->notifyInvited($session, 'live_reminder');
        });
    }
}
