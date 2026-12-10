<?php

namespace App\Modules\Identity\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * An API token issued for one academy. The tenant_id column is filled from
 * the academy in scope when the token is created, and lookups only ever
 * see the current academy's tokens (global scope + row-level security).
 *
 * @property string $tenant_id
 */
class PersonalAccessToken extends SanctumToken
{
    use BelongsToTenant;
}
