<?php

namespace App\Modules\Messaging\Services;

use Carbon\CarbonImmutable;

/**
 * Marketing quiet hours (Egypt: 09:00-21:00 Cairo time, not on Friday or
 * Saturday). Returns when a promotional SMS to this number may go, or
 * null when it may go now. Public holidays are not known here.
 */
class QuietHours
{
    public function holdUntil(string $e164, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        $rules = (array) config('m3een.messaging.quiet_hours');
        if (PhoneNumbers::countryOf($e164, (array) ($rules['countries'] ?? [])) === null) {
            return null;
        }

        $tz = (string) ($rules['timezone'] ?? 'UTC');
        $start = (int) ($rules['start'] ?? 9);
        $end = (int) ($rules['end'] ?? 21);
        $daysOff = array_map('intval', (array) ($rules['days_off'] ?? []));

        $local = ($now ?? CarbonImmutable::now())->setTimezone($tz);
        $allowed = fn (CarbonImmutable $t) => ! in_array($t->dayOfWeek, $daysOff, true) && $t->hour >= $start && $t->hour < $end;

        if ($allowed($local)) {
            return null;
        }

        $next = $local->hour >= $end ? $local->addDay()->setTime($start, 0) : $local->setTime($start, 0);
        if ($next->lt($local)) {
            $next = $next->addDay();
        }
        while (in_array($next->dayOfWeek, $daysOff, true)) {
            $next = $next->addDay();
        }

        return $next->utc();
    }
}
