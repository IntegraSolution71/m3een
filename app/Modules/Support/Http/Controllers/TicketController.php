<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Models\SupportTicketMessage;
use App\Modules\Support\Services\SupportTickets;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/support on an academy's host: the academy's tickets with M3een
 * support (support.tickets). Scope "all" sees every ticket of the academy,
 * scope "own" only the tickets the person opened. Staff-only notes are
 * never shown here.
 */
class TicketController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request, PlatformSettings $settings): Response
    {
        $me = $this->me($request);

        return Inertia::render('manage/support/index', [
            'tickets' => $this->visible($me)->latest('last_message_at')->limit(200)->get()
                ->map(fn (SupportTicket $t) => [
                    ...$t->only(['id', 'number', 'subject', 'category', 'priority', 'status']),
                    'last_message_at' => $t->last_message_at->toIso8601String(),
                ]),
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
            'supportEmail' => $settings->get('support_email'),
            'canApproveAccess' => $this->authorizer->allows($me, 'support_access.approve'),
        ]);
    }

    public function store(Request $request, SupportTickets $tickets): RedirectResponse
    {
        $this->me($request);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(SupportTicket::CATEGORIES)],
            'priority' => ['required', Rule::in(SupportTicket::PRIORITIES)],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $ticket = $tickets->open($request->user(), [
            'subject' => $data['subject'],
            'category' => $data['category'],
            'priority' => $data['priority'],
            'body' => $data['body'],
        ]);

        return to_route('manage.support.show', $ticket->id);
    }

    public function show(Request $request, string $ticket): Response
    {
        $found = $this->find($request, $ticket);

        return Inertia::render('manage/support/show', [
            'ticket' => [
                ...$found->only(['id', 'number', 'subject', 'category', 'priority', 'status']),
                'created_at' => $found->created_at->toIso8601String(),
            ],
            'messages' => $found->messages()->where('internal', false)->with('author:id,name')->orderBy('created_at')->get()
                ->map(fn (SupportTicketMessage $m) => [
                    'id' => $m->id,
                    'side' => $m->side,
                    'body' => $m->body,
                    // Staff names stay private; the academy sees "M3een support".
                    'author' => $m->side === 'academy' ? $m->author?->name : null,
                    'at' => $m->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function reply(Request $request, string $ticket, SupportTickets $tickets): RedirectResponse
    {
        $found = $this->find($request, $ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);

        $tickets->reply($found, $request->user(), 'academy', $data['body']);

        return back();
    }

    public function close(Request $request, string $ticket, SupportTickets $tickets): RedirectResponse
    {
        $tickets->close($this->find($request, $ticket));

        return back();
    }

    private function find(Request $request, string $ticket): SupportTicket
    {
        return $this->visible($this->me($request))->findOrFail($ticket);
    }

    /** @return Builder<SupportTicket> */
    private function visible(Membership $me): Builder
    {
        $query = SupportTicket::query();

        return $this->authorizer->allowsEverywhere($me, 'support.tickets')
            ? $query
            : $query->where('opened_by', $me->user_id);
    }

    private function me(Request $request): Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($me !== null && $this->authorizer->allows($me, 'support.tickets'), 403);

        return $me;
    }
}
