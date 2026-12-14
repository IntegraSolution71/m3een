<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Messaging\Services\Messenger;
use App\Modules\Notifications\Jobs\EmailNotification;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use Illuminate\Support\Facades\DB;

/**
 * Sends a notification to members of the academy in scope: one in-app
 * row each, and an email (queued, in the academy's name) to those who
 * have not turned that kind of email off, and (phase 8) an SMS or WhatsApp
 * message to those who opted in, through the academy's own accounts.
 *
 * Text is never stored. "notification.<type>.title" and ".body" are
 * translated with the given values when shown or emailed.
 */
class Notifier
{
    /**
     * @param  list<string>  $membershipIds
     * @param  array<string, string|int|null>  $data
     * @param  bool|null  $messages  SMS/WhatsApp: null = as configured for the kind
     * @return int how many members were notified
     */
    public function send(array $membershipIds, string $type, array $data, ?string $url = null, bool $email = true, ?bool $messages = null): int
    {
        $ids = array_values(array_unique($membershipIds));
        if ($ids === []) {
            return 0;
        }

        $preferences = NotificationPreference::query()->whereIn('membership_id', $ids)->get()->keyBy('membership_id');
        $emailIds = [];

        DB::transaction(function () use ($ids, $type, $data, $url, $email, $messages, $preferences, &$emailIds) {
            $created = [];
            foreach ($ids as $id) {
                $notification = Notification::query()->create([
                    'membership_id' => $id,
                    'type' => $type,
                    'data' => $data,
                    'url' => $url,
                ]);

                $created[] = $notification;

                $preference = $preferences->get($id);
                if ($email && ($preference === null || $preference->wantsEmail($type))) {
                    $emailIds[] = $notification->id;
                }
            }

            app(Messenger::class)->queue($created, $type, $preferences, $messages);
        });

        foreach ($emailIds as $notificationId) {
            EmailNotification::dispatch($notificationId)->afterCommit();
        }

        return count($ids);
    }
}
