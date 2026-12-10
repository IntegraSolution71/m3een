<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After auth:sanctum. Refuses a token issued for another academy (row-level
 * security already hides it; this is the explicit second check) and binds
 * the user for the database policies.
 */
class BindApiUser
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly DatabaseScope $scope,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || $token->tenant_id !== $this->context->id()) {
            abort(401);
        }

        $this->scope->bindUser((string) $user->getAuthIdentifier());

        return $next($request);
    }
}
