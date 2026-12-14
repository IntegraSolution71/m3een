<?php

namespace App\Modules\Messaging\Services;

/**
 * Phone numbers in E.164 (+ and 8 to 15 digits). A local Egyptian mobile
 * number (01xxxxxxxxx) gets the default country code. Arabic-Indic digits
 * are accepted.
 */
final class PhoneNumbers
{
    public static function normalize(?string $input, ?string $defaultCountry = null): ?string
    {
        if ($input === null) {
            return null;
        }

        $s = strtr(trim($input), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $plus = str_starts_with($s, '+') || str_starts_with($s, '00');
        $digits = preg_replace('/\D+/', '', $s) ?? '';

        if (str_starts_with($s, '00')) {
            $digits = substr($digits, 2);
        }

        if (! $plus) {
            $country = $defaultCountry ?? (string) config('m3een.messaging.default_country_code', '20');
            // A national number with its trunk 0 (Egypt: 01xxxxxxxxx).
            $digits = $country.ltrim($digits, '0');
        }

        return preg_match('/^[1-9][0-9]{7,14}$/', $digits) === 1 ? '+'.$digits : null;
    }

    /** The last digits only, for delivery logs. */
    public static function hint(string $e164): string
    {
        return '…'.substr($e164, -4);
    }

    /** @param array<int|string, int|string> $codes */
    public static function countryOf(string $e164, array $codes): ?string
    {
        foreach ($codes as $code) {
            if (str_starts_with($e164, '+'.$code)) {
                return (string) $code;
            }
        }

        return null;
    }
}
