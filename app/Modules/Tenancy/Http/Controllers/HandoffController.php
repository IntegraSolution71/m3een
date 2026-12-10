<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Receives the one-time link from app.m3een.io on the academy's own host.
 * The link is signed, expires in a minute, works once, and only for the
 * academy whose host it arrives on.
 */
class HandoffController extends Controller
{
    public function __invoke(Request $request, TenantContext $context): RedirectResponse
    {
        abort_unless($request->hasValidRelativeSignature(), 403);
        abort_unless($request->query('tenant') === $context->id(), 403);

        $nonce = (string) $request->query('nonce');
        abort_unless(strlen($nonce) === 40 && Cache::add('m3een:handoff:'.$nonce, true, 300), 403);

        $user = User::query()->whereKey($request->query('user'))->firstOrFail();
        abort_unless($context->membershipFor($user->id)?->isActive(), 403);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        // "next" is part of the signed URL; still, only a local path is followed.
        $next = (string) $request->query('next', '');

        return preg_match('#^/(?!/)[^\s\\\\]*$#', $next) === 1
            ? redirect()->to($next)
            : redirect()->route('dashboard');
    }
}
