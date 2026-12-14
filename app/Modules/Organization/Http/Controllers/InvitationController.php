<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Services\Invitations;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /invitations/{token} on the academy's host: the invited person, signed
 * in with the invited e-mail address, accepts and joins with the role.
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token, Invitations $invitations, TenantContext $context): Response
    {
        $invitation = $invitations->findByToken($token);
        abort_if($invitation === null, 404);

        return Inertia::render('academy/invitation', [
            'token' => $token,
            'academy' => $context->require()->name,
            'role' => $invitation->role->label(),
            'state' => $invitation->state(),
            'emailMatches' => Str::lower($request->user()->email) === $invitation->email,
            'invitedEmail' => $invitation->email,
        ]);
    }

    public function accept(Request $request, string $token, Invitations $invitations): RedirectResponse
    {
        $invitation = $invitations->findByToken($token);
        abort_if($invitation === null, 404);

        $invitations->accept($invitation, $request->user());

        return to_route('dashboard')->with('status', 'invitation-accepted');
    }
}
