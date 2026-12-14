<?php

namespace App\Modules\Messaging\Jobs;

use App\Modules\Identity\Models\Membership;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Messaging\Channels\ChannelException;
use App\Modules\Messaging\Channels\ChannelRegistry;
use App\Modules\Messaging\Channels\OutgoingMessage;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Messaging\Services\PhoneNumbers;
use App\Modules\Messaging\Services\QuietHours;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Tenancy\Jobs\TenantJob;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one SMS or WhatsApp message, inside the academy's scope, through
 * the academy's own account. The number is read from the member's account
 * at send time and never stored in full. A delivery that is no longer
 * queued is never sent twice.
 */
class SendMessage implements ShouldQueue
{
    use Queueable, TenantJob;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $deliveryId)
    {
        $this->captureTenant();
    }

    public function handle(ChannelRegistry $registry, QuietHours $quiet, TenantContext $context): void
    {
        $delivery = MessageDelivery::query()->find($this->deliveryId);
        if ($delivery === null || $delivery->status !== MessageDelivery::QUEUED) {
            return;
        }
        if ($delivery->not_before !== null && $delivery->not_before->isFuture()) {
            return;
        }

        $member = Membership::query()->with('user:id,name,phone,locale')->find($delivery->membership_id);
        $phone = PhoneNumbers::normalize($member?->user?->phone);
        if ($member === null || ! $member->isActive() || $phone === null) {
            $this->finish($delivery, MessageDelivery::SKIPPED, __('No mobile number.'));

            return;
        }

        $account = $delivery->integration_account_id !== null ? IntegrationAccount::query()->find($delivery->integration_account_id) : null;
        if ($account === null || ! $account->isActive() || ! $account->is_enabled) {
            $this->finish($delivery, MessageDelivery::SKIPPED, __('The account is not connected.'));

            return;
        }

        $notification = $delivery->notification_id !== null ? Notification::query()->find($delivery->notification_id) : null;
        if ($notification === null) {
            $this->finish($delivery, MessageDelivery::SKIPPED, null);

            return;
        }

        // Announcements may be promotional: SMS keeps to quiet hours.
        if ($delivery->channel === 'sms' && $notification->type === 'announcement' && $delivery->not_before === null) {
            $hold = $quiet->holdUntil($phone);
            if ($hold !== null) {
                $delivery->forceFill(['not_before' => $hold, 'to_hint' => PhoneNumbers::hint($phone)])->save();

                return;
            }
        }

        $tenant = $context->require();
        $locale = in_array($member->user->locale, (array) config('m3een.locales'), true) ? (string) $member->user->locale : $tenant->default_locale;
        $data = array_map(fn ($v) => (string) $v, $notification->data);
        $title = __("notification.{$notification->type}.title", $data, $locale);
        $link = $notification->url !== null ? rtrim($tenant->url(), '/').$notification->url : $tenant->url();

        $message = new OutgoingMessage(
            to: $phone,
            text: mb_substr($tenant->name.': '.$title."\n".$link, 0, 600),
            params: [$tenant->name, $title, $link],
            locale: $locale,
            statusCallbackUrl: $account->messagingWebhookUrl(),
        );

        try {
            $id = $registry->forProvider($account->provider)->send($account, $message);
        } catch (ChannelException $e) {
            if ($e->permanent || $this->attempts() >= $this->tries) {
                $this->finish($delivery, MessageDelivery::FAILED, $e->getMessage(), $phone);

                return;
            }

            throw $e;
        }

        $delivery->forceFill([
            'status' => MessageDelivery::SENT,
            'provider_message_id' => $id,
            'to_hint' => PhoneNumbers::hint($phone),
            'sent_at' => now(),
            'error' => null,
        ])->save();
    }

    public function failed(?Throwable $e): void
    {
        $delivery = MessageDelivery::query()->find($this->deliveryId);
        if ($delivery !== null && $delivery->status === MessageDelivery::QUEUED) {
            $this->finish($delivery, MessageDelivery::FAILED, $e !== null ? mb_substr($e->getMessage(), 0, 300) : null);
        }
    }

    private function finish(MessageDelivery $delivery, string $status, ?string $error, ?string $phone = null): void
    {
        $delivery->forceFill([
            'status' => $status,
            'error' => $error,
            'to_hint' => $phone !== null ? PhoneNumbers::hint($phone) : $delivery->to_hint,
        ])->save();
    }
}
