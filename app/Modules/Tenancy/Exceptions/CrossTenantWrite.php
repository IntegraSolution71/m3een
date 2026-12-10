<?php

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;

class CrossTenantWrite extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self("Refused to write {$model} for a tenant other than the one in scope.");
    }
}
