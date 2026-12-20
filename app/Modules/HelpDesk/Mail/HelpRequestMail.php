<?php

namespace App\Modules\HelpDesk\Mail;

use App\Modules\Branding\Mail\AcademyMailable;
use Illuminate\Mail\Mailables\Content;

/**
 * To the person who wrote to the academy: "we received your message"
 * (kind received) or the staff's reply (kind reply), with their private
 * link to the conversation.
 */
class HelpRequestMail extends AcademyMailable
{
    public function __construct(
        public string $kind,
        public string $reference,
        public string $topic,
        public string $messageText,
        public string $link,
    ) {
        parent::__construct();
    }

    protected function subjectLine(): string
    {
        return $this->kind === 'reply'
            ? __('Re: :subject [:reference]', ['subject' => $this->topic, 'reference' => $this->reference])
            : __('We received your message [:reference]', ['reference' => $this->reference]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.help-request');
    }
}
