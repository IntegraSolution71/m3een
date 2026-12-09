<?php

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;

/**
 * Thrown when tenant data is touched with no academy in scope. Failing
 * loudly here is the application-level twin of row-level security
 * returning no rows.
 */
class MissingTenantContext extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self("No tenant in scope while accessing {$model}.");
    }
}
