<?php

namespace App\Modules\Tenancy\Http\Middleware;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** @internal Carries a server-error response out of the request transaction. */
final class RollbackRequest extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('Request failed; transaction rolled back.');
    }
}
