<?php

namespace App\Modules\Payments\Gateways;

/** Minor units (piastres, cents) to and from the decimal strings some providers want. */
final class Money
{
    public static function decimal(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    public static function minor(string|int|float|null $decimal): ?int
    {
        if ($decimal === null || $decimal === '') {
            return null;
        }

        return (int) round(((float) $decimal) * 100);
    }
}
