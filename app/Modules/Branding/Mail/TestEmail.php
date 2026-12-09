<?php

namespace App\Modules\Branding\Mail;

use Illuminate\Mail\Mailables\Content;

/** Sent from the email settings page so the owner can see how mail looks. */
class TestEmail extends AcademyMailable
{
    protected function subjectLine(): string
    {
        return __('Test email from :name', ['name' => $this->academyName]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.academy-test');
    }
}
