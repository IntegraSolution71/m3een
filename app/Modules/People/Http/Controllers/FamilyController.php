<?php

namespace App\Modules\People\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Membership;
use App\Modules\People\Services\Guardians;
use App\Modules\People\Services\ParentLinks;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Family": a student links their parents with a one-time code, and a
 * parent enters their child's code. Both sides see who is linked.
 */
class FamilyController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ParentLinks $links,
        private readonly Guardians $guardians,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        $invite = $this->links->openInvite($me);

        $parents = GuardianLink::query()
            ->where('student_membership_id', $me->id)
            ->whereNotNull('verified_at')
            ->get()
            ->map(function (GuardianLink $link) {
                $parent = Membership::query()->with('user:id,name')->find($link->parent_membership_id);

                return ['id' => $link->id, 'name' => $parent?->user->name, 'relationship' => $link->relationship];
            })
            ->values();

        return Inertia::render('family/index', [
            'parents' => $parents,
            'children' => $this->guardians->childrenOf($me)->map(fn (Membership $c) => ['id' => $c->id, 'name' => $c->user->name])->values(),
            // Shown once, right after it is made: only its hash is kept.
            'newCode' => $request->session()->get('parent_code'),
            'codeExpiresAt' => $invite?->expires_at->toIso8601String(),
            'validDays' => ParentLinks::VALID_DAYS,
        ]);
    }

    public function code(Request $request): RedirectResponse
    {
        $code = $this->links->newCode($this->me($request));

        return back()->with('parent_code', $code);
    }

    public function link(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'relationship' => ['nullable', 'in:mother,father,guardian,other'],
        ]);

        $child = $this->links->redeem($this->me($request), $data['code'], $data['relationship'] ?? null);

        return redirect()->route('children.show', $child->id)->with('status', 'child-linked');
    }

    public function unlink(Request $request, GuardianLink $link): RedirectResponse
    {
        $this->links->unlink($this->me($request), $link);

        return back()->with('status', 'parent-removed');
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
