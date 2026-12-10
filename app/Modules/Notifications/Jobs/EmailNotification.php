<?php

namespace App\Modules\Notifications\Jobs;

use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Tenancy\Jobs\TenantJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Emails one notification to its member, inside the academy's scope.
 * Sending twice is avoided by emailed_at.
 */
class EmailNotification implements ShouldQueue
{
    use Queueable, TenantJob;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $notificationId)
    {
        $this->captureTenant();
    }

    public function handle(): void
    {
        $notification = Notification::query()->find($this->notificationId);
        if ($notification === null || $notification->emailed_at !== null) {
            return;
        }

        $member = Membership::query()->with('user:id,name,email,locale')->find($notification->membership_id);
        if ($member === null || ! $member->isActive() || $member->user?->email === null) {
            return;
        }

        Mail::to($member->user->email, $member->user->name)->send(new NotificationMail($notification, $member->user->locale));
        $notification->forceFill(['emailed_at' => now()])->save();
    }
}
