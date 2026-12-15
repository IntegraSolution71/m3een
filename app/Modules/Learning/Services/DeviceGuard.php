<?php

namespace App\Modules\Learning\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\StudentDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The academy's device limit. Each browser gets a random token in a
 * long-lived cookie; the first N browsers a student opens lessons in are
 * remembered, and further ones are refused until staff remove a device.
 *
 * Only enrolled students are counted: staff, visitors on preview lessons
 * and parents are never limited.
 */
class DeviceGuard
{
    public const string COOKIE = 'm3een_device';

    /** How often last_seen_at is written for a known device. */
    private const int TOUCH_MINUTES = 10;

    public function __construct(private readonly AuditLogger $audit) {}

    public function limit(): ?int
    {
        return AcademySettings::current()->device_limit;
    }

    /**
     * Whether this browser may open the student's lessons. Registers the
     * browser when a place is free.
     */
    public function admits(Request $request, Membership $student): bool
    {
        $limit = $this->limit();
        if ($limit === null) {
            return true;
        }

        $hash = hash('sha256', $this->token($request));

        return DB::transaction(function () use ($request, $student, $limit, $hash) {
            // One student opening two new browsers at once still gets one place each.
            Membership::query()->whereKey($student->id)->lockForUpdate()->first();

            $known = StudentDevice::query()->active()
                ->where('membership_id', $student->id)
                ->where('token_hash', $hash)
                ->first();

            if ($known !== null) {
                if ($known->last_seen_at->lt(now()->subMinutes(self::TOUCH_MINUTES))) {
                    $known->forceFill(['last_seen_at' => now()])->save();
                }

                return true;
            }

            $used = StudentDevice::query()->active()->where('membership_id', $student->id)->count();
            if ($used >= $limit) {
                $this->audit->record('learning.device_refused', $student, after: ['limit' => $limit, 'label' => self::label($request->userAgent())]);

                return false;
            }

            $device = StudentDevice::query()->create([
                'membership_id' => $student->id,
                'token_hash' => $hash,
                'label' => self::label($request->userAgent()),
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
            $this->audit->record('learning.device_added', $device, after: ['label' => $device->label]);

            return true;
        });
    }

    /** @return list<array{id: string, label: string, first_seen_at: string, last_seen_at: string}> */
    public function devicesOf(Membership $student): array
    {
        return array_values(StudentDevice::query()->active()
            ->where('membership_id', $student->id)
            ->orderBy('first_seen_at')
            ->get()
            ->map(fn (StudentDevice $d) => $d->present())
            ->all());
    }

    public function remove(StudentDevice $device, Membership $by): void
    {
        if ($device->removed_at !== null) {
            return;
        }

        $device->forceFill(['removed_at' => now(), 'removed_by' => $by->id])->save();
        $this->audit->record('learning.device_removed', $device, after: ['label' => $device->label]);
    }

    /** A short, human name for a browser: "Chrome on Android". */
    public static function label(?string $userAgent): string
    {
        $ua = (string) $userAgent;

        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X'), str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/'), str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/'), str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome/'), str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => null,
        };

        $label = match (true) {
            $browser !== null && $os !== null => "{$browser} · {$os}",
            default => $browser ?? $os ?? 'Unknown device',
        };

        return Str::limit($label, 120, '');
    }

    /**
     * This browser's token, from its cookie, or a new one that is sent
     * back with the response. Five years: the device stays the same
     * device until the student clears the site's data.
     */
    private function token(Request $request): string
    {
        $token = $request->cookie(self::COOKIE);
        if (is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1) {
            return $token;
        }

        $token = Str::random(40);
        Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 365 * 5, secure: $request->isSecure(), httpOnly: true, sameSite: 'lax'));
        // Later calls in this request see the same device.
        $request->cookies->set(self::COOKIE, $token);

        return $token;
    }
}
