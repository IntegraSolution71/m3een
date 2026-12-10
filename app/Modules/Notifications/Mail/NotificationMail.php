<?php

namespace App\Modules\Notifications\Mail;

use App\Modules\Branding\Mail\AcademyMailable;
use App\Modules\Notifications\Models\Announcement;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Mail\Mailables\Content;

/** A notification by email, in the academy's name and the reader's language. */
class NotificationMail extends AcademyMailable
{
    public string $heading = '';

    public string $text = '';

    public ?string $actionUrl = null;

    public function __construct(Notification $notification, ?string $locale = null)
    {
        parent::__construct();

        if ($locale !== null && in_array($locale, (array) config('m3een.locales'), true)) {
            $this->locale($locale);
        }

        $this->withLocale($this->locale ?? app()->getLocale(), function () use ($notification) {
            $data = array_map(fn ($v) => (string) $v, $notification->data);
            $this->heading = __("notification.{$notification->type}.title", $data);
            $this->text = __("notification.{$notification->type}.body", $data);
        });

        // An announcement's own words go in the email as written.
        if ($notification->type === 'announcement' && isset($notification->data['announcement'])) {
            $body = Announcement::query()->whereKey((string) $notification->data['announcement'])->value('body');
            $this->text = is_string($body) ? $body : $this->text;
        }

        $this->actionUrl = $notification->url === null ? null : rtrim($this->academyUrl, '/').$notification->url;
    }

    protected function subjectLine(): string
    {
        return $this->heading;
    }

    public function content(): Content
    {
        return new Content(view: 'mail.notification');
    }
}
