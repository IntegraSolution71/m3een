<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\MembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A person with an M3een account who is not yet in this academy can join
 * it as a student. Academy settings to close self sign-up come in P3.
 */
class JoinAcademyController extends Controller
{
    public function __invoke(Request $request, MembershipService $memberships): RedirectResponse
    {
        $memberships->joinAsStudent($request->user());

        return redirect()->route('dashboard');
    }
}
