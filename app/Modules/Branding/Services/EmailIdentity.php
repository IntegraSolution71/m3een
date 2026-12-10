<?php

namespace App\Modules\Branding\Services;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Mail\Mailables\Address;

/**
 * Who academy mail comes from. The address is always M3een's own verified
 * sending address (so SPF, DKIM and DMARC pass); the name is the
 * academy's, and replies go to the academy's reply-to address.
 */
class EmailIdentity
{
    public function __construct(private readonly TenantContext $context) {}

    public function from(): Address
    {
        $tenant = $this->context->require();
        $name = AcademySettings::current()->email_from_name ?: $tenant->name;

        return new Address((string) config('m3een.mail.from_address'), $name);
    }

    public function replyTo(): ?Address
    {
        $settings = AcademySettings::current();
        $address = $settings->email_reply_to ?: $settings->contact_email;

        return $address === null ? null : new Address($address, $this->from()->name);
    }
}
