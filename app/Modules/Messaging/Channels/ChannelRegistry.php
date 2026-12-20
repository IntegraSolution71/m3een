<?php

namespace App\Modules\Messaging\Channels;

/** The messaging providers by integration_accounts.provider. */
class ChannelRegistry
{
    public const array PROVIDERS = ['twilio' => 'sms', 'cequens' => 'sms', 'smsmisr' => 'sms', 'whatsapp' => 'whatsapp'];

    /** An academy connects one of these at a time. */
    public const array SMS_PROVIDERS = ['twilio', 'cequens', 'smsmisr'];

    public function forProvider(string $provider): MessagingChannel
    {
        return match ($provider) {
            'twilio' => app(TwilioSms::class),
            'cequens' => app(CequensSms::class),
            'smsmisr' => app(SmsMisrSms::class),
            'whatsapp' => app(WhatsAppCloud::class),
            default => throw new \InvalidArgumentException("Unknown messaging provider {$provider}"),
        };
    }

    public static function providerFor(string $channel): string
    {
        return (string) array_search($channel, self::PROVIDERS, true);
    }

    /** @return list<string> */
    public static function providersOf(string $channel): array
    {
        return array_keys(array_filter(self::PROVIDERS, fn ($c) => $c === $channel));
    }
}
