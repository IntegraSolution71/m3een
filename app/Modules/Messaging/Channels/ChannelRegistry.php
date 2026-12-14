<?php

namespace App\Modules\Messaging\Channels;

/** The messaging providers by integration_accounts.provider. */
class ChannelRegistry
{
    public const array PROVIDERS = ['twilio' => 'sms', 'whatsapp' => 'whatsapp'];

    public function forProvider(string $provider): MessagingChannel
    {
        return match ($provider) {
            'twilio' => app(TwilioSms::class),
            'whatsapp' => app(WhatsAppCloud::class),
            default => throw new \InvalidArgumentException("Unknown messaging provider {$provider}"),
        };
    }

    public static function providerFor(string $channel): string
    {
        return (string) array_search($channel, self::PROVIDERS, true);
    }
}
