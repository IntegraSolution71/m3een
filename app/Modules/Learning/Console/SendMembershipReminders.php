<?php

namespace App\Modules\Learning\Console;

use App\Modules\Courses\Models\Bundle;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\BundleEnrollment;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled daily: tells each student whose monthly membership ends within
 * three days that it is time to renew, once per period. The list comes from
 * a SECURITY DEFINER function returning ids only; each reminder is then
 * sent inside its own academy's scope.
 */
class SendMembershipReminders extends Command
{
    protected $signature = 'm3een:membership-reminders';

    protected $description = 'Remind students that their monthly membership ends soon';

    public function handle(DatabaseScope $scope, BundleEnrollment $bundles, Notifier $notifier): int
    {
        $rows = DB::select('SELECT tenant_id, membership_id, bundle_id FROM m3een_memberships_due_for_reminder(?)', [now()->toIso8601String()]);
        $sent = 0;

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            $scope->run($tenant, function () use ($row, $bundles, $notifier, &$sent) {
                $bundle = Bundle::query()->whereKey($row->bundle_id)->first();
                $student = Membership::query()->whereKey($row->membership_id)->first();
                if ($bundle === null || $student === null || ! $bundle->renews) {
                    return;
                }

                $until = $bundles->paidUntil($bundle, $student);
                if ($until === null || $until->isPast()) {
                    return;
                }

                $notifier->send([$student->id], 'membership_ending', [
                    'bundle' => $bundle->title,
                    'date' => $until->toDateString(),
                ], route('site.bundles.show', $bundle->slug, false));

                Enrollment::query()
                    ->where('bundle_id', $bundle->id)
                    ->where('student_membership_id', $student->id)
                    ->whereNull('renewal_reminded_at')
                    ->update(['renewal_reminded_at' => now()]);
                $sent++;
            });
        }

        $this->info($sent.' membership reminder(s) sent.');

        return self::SUCCESS;
    }
}
