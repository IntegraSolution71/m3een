<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Billing\Services\Entitlements;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Issues an API token for the academy of this host. The plain token is
 * shown once. Tokens expire after 90 days.
 */
class ApiTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        app(Entitlements::class)->ensureFeature('api_access');

        $token = $request->user()->createToken($data['name'], ['*'], now()->addDays(90));

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ], 201);
    }
}
