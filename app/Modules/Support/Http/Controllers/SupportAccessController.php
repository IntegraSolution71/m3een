<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Support\Models\SupportAccessGrant;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportAccess;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/support-access on an academy's host (support_access.approve):
 * requests from M3een support, access in force, offering access, revoking
 * it, and the history.
 */
class SupportAccessController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly SupportAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        $this->me($request);

        return Inertia::render('manage/support-access', [
            'grants' => SupportAccessGrant::query()->with(['ticket:id,number', 'requester:id,name'])->latest()->limit(100)->get()
                ->map(fn (SupportAccessGrant $g) => [
                    'id' => $g->id,
                    'reason' => $g->reason,
                    'hours' => $g->hours,
                    'status' => $g->displayStatus(),
                    'offered' => $g->requested_by === null,
                    'requester' => $g->requester?->name,
                    'ticket' => $g->ticket?->number,
                    'decided_at' => $g->decided_at?->toIso8601String(),
                    'expires_at' => $g->expires_at?->toIso8601String(),
                    'revoked_at' => $g->revoked_at?->toIso8601String(),
                    'created_at' => $g->created_at->toIso8601String(),
                ]),
            'maxHours' => $this->access->maxHours(),
            'views' => AuditLog::query()->where('action', 'support.viewed')->latest('created_at')->limit(50)->get()
                ->map(fn ($l) => ['section' => $l->after['section'] ?? null, 'at' => $l->created_at->toIso8601String()]),
        ]);
    }

    public function offer(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        $data = $request->validate([
            'hours' => ['required', 'integer', 'min:1', 'max:168'],
            'reason' => ['required', 'string', 'max:500'],
            'ticket' => ['nullable', 'string', 'max:20'],
        ]);
        $ticket = isset($data['ticket']) ? SupportTicket::query()->where('number', $data['ticket'])->first() : null;

        $this->access->offer($me, (int) $data['hours'], $data['reason'], $ticket);

        return back()->with('status', 'support-access-given');
    }

    public function approve(Request $request, string $grant): RedirectResponse
    {
        $me = $this->me($request);
        $data = $request->validate(['hours' => ['nullable', 'integer', 'min:1', 'max:168']]);

        $this->access->approve(SupportAccessGrant::query()->findOrFail($grant), $me, isset($data['hours']) ? (int) $data['hours'] : null);

        return back()->with('status', 'support-access-given');
    }

    public function decline(Request $request, string $grant): RedirectResponse
    {
        $this->access->decline(SupportAccessGrant::query()->findOrFail($grant), $this->me($request));

        return back();
    }

    public function revoke(Request $request, string $grant): RedirectResponse
    {
        $this->me($request);
        $this->access->revoke(SupportAccessGrant::query()->findOrFail($grant), $request->user());

        return back()->with('status', 'support-access-revoked');
    }

    private function me(Request $request): Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->authorizer->allowsEverywhere($me, 'support_access.approve'), 403);

        return $me;
    }
}
