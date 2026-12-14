<?php

namespace App\Modules\Organization\Mail;

use App\Modules\Branding\Mail\AcademyMailable;
use Illuminate\Mail\Mailables\Content;

/** "You are invited to join <academy> as <role>", with a one-time link. */
class InvitationMail extends AcademyMailable
{
    public function __construct(public string $roleName, public string $acceptUrl, public string $inviterName)
    {
        parent::__construct();
    }

    protected function subjectLine(): string
    {
        return __('You are invited to join :name', ['name' => $this->academyName]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.academy-invitation');
    }
}
