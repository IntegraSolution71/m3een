<?php

namespace App\Modules\Branding\Mail;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Services\EmailIdentity;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Base class for every email an academy sends to its people. It carries
 * the academy's sender name, reply-to and colours. Build it inside the
 * academy's scope (a request on its host, or a TenantJob).
 */
abstract class AcademyMailable extends Mailable
{
    public string $academyName = '';

    public string $primaryColor = '#0F766E';

    public string $academyUrl = '';

    /** Resolved when the mail is built, so a queued mail needs no scope to send. */
    protected Address $sender;

    protected ?Address $replyAddress;

    public function __construct()
    {
        $tenant = app(TenantContext::class)->require();
        $identity = app(EmailIdentity::class);

        $this->academyName = $tenant->name;
        $this->primaryColor = AcademySettings::current()->primary_color;
        $this->academyUrl = $tenant->url();
        $this->sender = $identity->from();
        $this->replyAddress = $identity->replyTo();
        $this->locale($tenant->default_locale);
    }

    abstract protected function subjectLine(): string;

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->sender,
            replyTo: $this->replyAddress === null ? [] : [$this->replyAddress],
            subject: $this->subjectLine(),
        );
    }
}
