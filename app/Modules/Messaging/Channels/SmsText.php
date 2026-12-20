<?php

namespace App\Modules\Messaging\Channels;

/** Whether SMS text fits the plain GSM 7-bit alphabet (otherwise Unicode/Arabic). */
final class SmsText
{
    private const string GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";

    public static function isGsm(string $text): bool
    {
        foreach (mb_str_split($text) as $char) {
            if (! str_contains(self::GSM, $char)) {
                return false;
            }
        }

        return true;
    }
}
