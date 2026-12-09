<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Jobs\EmailNotification;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use Illuminate\Support\Facades\DB;

/**
 * Sends a notification to members of the academy in scope: one in-app
 * row each, and an email (queued, in the academy's name) to those who
 * have not turned that kind of email off.
 *
 * Text is never stored. "notification.<type>.title" and ".body" are
 * translated with the given values when shown or emailed.
 */
class Notifier
{
    /**
     * @param  list<string>  $membershipIds
     * @param  array<string, string|int|null>  $data
     * @return int how many members were notified
     */
    public function send(array $membershipIds, string $type, array $data, ?string $url = null, bool $email = true): int
    {
        $ids = array_values(array_unique($membershipIds));
        if ($ids === []) {
            return 0;
        }

        $preferences = NotificationPreference::query()->whereIn('membership_id', $ids)->get()->keyBy('membership_id');
        $emailIds = [];

        DB::transaction(function () use ($ids, $type, $data, $url, $email, $preferences, &$emailIds) {
            foreach ($ids as $id) {
                $notification = Notification::query()->create([
                    'membership_id' => $id,
                    'type' => $type,
                    'data' => $data,
                    'url' => $url,
                ]);

                $preference = $preferences->get($id);
                if ($email && ($preference === null || $preference->wantsEmail($type))) {
                    $emailIds[] = $notification->id;
                }
            }
        });

        foreach ($emailIds as $notificationId) {
            EmailNotification::dispatch($notificationId)->afterCommit();
        }

        return count($ids);
    }
}
