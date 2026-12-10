<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * First middleware of every web and API request.
 *
 * Works out the academy from the host name alone, then runs the whole
 * request inside one database transaction with app.tenant_id set, so
 * row-level security applies to every query the request makes. A request
 * that ends in a server error is rolled back.
 */
class ResolveTenant
{
    public function __construct(
        private readonly DatabaseScope $scope,
        private readonly Authorizer $authorizer,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Long-running workers reuse the container; start from a clean slate.
        $this->authorizer->flush();

        $zone = HostZone::forHost($request->getHost());
        $request->attributes->set('m3een.zone', $zone);

        $tenant = null;

        if ($zone === HostZone::Tenant) {
            $row = DB::selectOne('SELECT tenant_id FROM m3een_resolve_host(?)', [$request->getHost()]);

            // Unknown or unverified host: a plain 404 that says nothing about
            // which academies exist.
            abort_if($row === null, 404);

            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;
        }

        try {
            return $this->scope->run($tenant, function () use ($request, $next, $tenant) {
                // Load the academy itself under its own scope.
                $tenant?->refresh();

                $response = $next($request);

                if ($response->getStatusCode() >= 500) {
                    throw new RollbackRequest($response);
                }

                return $response;
            });
        } catch (RollbackRequest $rollback) {
            return $rollback->response;
        }
    }
}
