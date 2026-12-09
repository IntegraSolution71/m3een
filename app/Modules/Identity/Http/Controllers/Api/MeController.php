<?php

namespace App\Modules\Identity\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __invoke(Request $request, TenantContext $context, Authorizer $authorizer): JsonResponse
    {
        $membership = $context->membershipFor($request->user()->id);

        return response()->json(['data' => [
            'user' => $request->user()->only(['id', 'name', 'email', 'locale']),
            'academy' => $context->require()->only(['id', 'name', 'slug', 'type', 'status']),
            'membership' => [
                'id' => $membership?->id,
                'roles' => $membership?->roleKeys() ?? [],
                'permissions' => $membership === null ? [] : $authorizer->permissionKeys($membership),
            ],
        ]]);
    }
}
