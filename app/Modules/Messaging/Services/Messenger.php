<?php

namespace App\Modules\Messaging\Services;

use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Messaging\Channels\ChannelRegistry;
use App\Modules\Messaging\Jobs\SendMessage;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use Illuminate\Support\Collection;

/**
 * Sends notifications by SMS and WhatsApp to members who opted in, through
 * the academy's own connected accounts. One delivery row per message; the
 * job sends it after the transaction commits.
 *
 * Only kinds in m3een.messaging.types go, and announcements only when the
 * sender asked. A member who muted a kind by email has muted it here too.
 */
class Messenger
{
    /** @var array<string, IntegrationAccount|null> */
    private array $accounts = [];

    /**
     * @param  list<Notification>  $notifications
     * @param  Collection<string, NotificationPreference>  $preferences  by membership id
     * @return int messages queued
     */
    public function queue(array $notifications, string $type, Collection $preferences, ?bool $force = null): int
    {
        $wanted = $force ?? in_array($type, (array) config('m3een.messaging.types'), true);
        if (! $wanted || $notifications === []) {
            return 0;
        }

        $channels = array_filter([
            'sms' => $this->smsAccount(),
            'whatsapp' => $this->account('whatsapp'),
        ]);
        if ($channels === []) {
            return 0;
        }

        $queued = 0;
        foreach ($notifications as $notification) {
            $preference = $preferences->get($notification->membership_id);
            if ($preference === null || in_array($type, $preference->email_muted_types, true)) {
                continue;
            }

            foreach ($channels as $channel => $account) {
                $optedIn = $channel === 'sms' ? $preference->sms_opted_in_at : $preference->whatsapp_opted_in_at;
                if ($optedIn === null) {
                    continue;
                }

                $delivery = MessageDelivery::query()->create([
                    'notification_id' => $notification->id,
                    'membership_id' => $notification->membership_id,
                    'channel' => $channel,
                    'integration_account_id' => $account->id,
                    'to_hint' => '…',
                ]);
                SendMessage::dispatch($delivery->id)->afterCommit();
                $queued++;
            }
        }

        return $queued;
    }

    /** The academy's one connected SMS provider (Twilio, CEQUENS or SMS Misr). */
    private function smsAccount(): ?IntegrationAccount
    {
        foreach (ChannelRegistry::SMS_PROVIDERS as $provider) {
            if (($account = $this->account($provider)) !== null) {
                return $account;
            }
        }

        return null;
    }

    private function account(string $provider): ?IntegrationAccount
    {
        if (! array_key_exists($provider, $this->accounts)) {
            $account = IntegrationAccount::forProvider($provider);
            $this->accounts[$provider] = $account !== null && $account->isActive() && $account->is_enabled ? $account : null;
        }

        return $this->accounts[$provider];
    }

    public static function channelOf(string $provider): ?string
    {
        return ChannelRegistry::PROVIDERS[$provider] ?? null;
    }
}
