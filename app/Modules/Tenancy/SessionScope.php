<?php

namespace App\Modules\Tenancy;

/** The value a session is bound to: an academy id, or "central" / "admin". */
final class SessionScope
{
    public const string KEY = 'm3een.scope';

    public function __construct(private readonly TenantContext $context) {}

    public function current(): string
    {
        return $this->context->id() ?? HostZone::current()->value;
    }
}
