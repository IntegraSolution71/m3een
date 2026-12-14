<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\PlatformStaff;
use App\Modules\Platform\Services\AcademyScope;
use App\Modules\Platform\Services\PlatformDirectory;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Models\SupportTicketMessage;
use App\Modules\Support\Services\SupportTickets;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The support desk on admin.m3een.io (platform.tickets.manage). The queue
 * lists ticket metadata across academies; a ticket is read and answered
 * inside its academy's scope, and only the support tables are touched.
 */
class TicketDeskController extends Controller
{
    public function __construct(
        private readonly PlatformDirectory $directory,
        private readonly AcademyScope $academies,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeDesk();
        $staff = $this->staffNames();

        return Inertia::render('admin/tickets/index', [
            'tickets' => array_map(fn ($t) => [
                'id' => $t->id,
                'academyId' => $t->tenant_id,
                'academy' => $t->academy,
                'slug' => $t->slug,
                'number' => $t->number,
                'subject' => $t->subject,
                'category' => $t->category,
                'priority' => $t->priority,
                'status' => $t->status,
                'assignee' => $t->assigned_staff_id === null ? null : ($staff[$t->assigned_staff_id] ?? '?'),
                'mine' => $t->assigned_staff_id === $request->user()->id,
                'lastMessageAt' => $t->last_message_at,
                'createdAt' => $t->created_at,
            ], $this->directory->tickets()),
        ]);
    }

    public function show(string $tenantId, string $ticket): Response
    {
        $this->authorizeDesk();

        $props = $this->academies->run($tenantId, function (Tenant $tenant) use ($ticket) {
            $found = SupportTicket::query()->with('opener:id,name,email')->findOrFail($ticket);

            return [
                'academy' => ['id' => $tenant->id, 'name' => $tenant->name, 'slug' => $tenant->slug, 'type' => $tenant->type],
                'ticket' => [
                    ...$found->only(['id', 'number', 'subject', 'category', 'priority', 'status', 'assigned_staff_id']),
                    'opener' => $found->opener?->only(['name', 'email']),
                    'created_at' => $found->created_at->toIso8601String(),
                ],
                'messages' => $found->messages()->with('author:id,name')->orderBy('created_at')->get()
                    ->map(fn (SupportTicketMessage $m) => [
                        'id' => $m->id,
                        'side' => $m->side,
                        'internal' => $m->internal,
                        'body' => $m->body,
                        'author' => $m->author?->name,
                        'at' => $m->created_at->toIso8601String(),
                    ]),
            ];
        });

        return Inertia::render('admin/tickets/show', [...$props, 'staff' => $this->staffNames()]);
    }

    public function reply(Request $request, string $tenantId, string $ticket, SupportTickets $tickets): RedirectResponse
    {
        $this->authorizeDesk();
        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'internal' => ['boolean'],
        ]);

        $this->academies->run($tenantId, function () use ($tickets, $ticket, $data, $request) {
            $found = SupportTicket::query()->findOrFail($ticket);
            $tickets->reply($found, $request->user(), 'staff', $data['body'], (bool) ($data['internal'] ?? false));
            if ($found->assigned_staff_id === null) {
                $found->update(['assigned_staff_id' => $request->user()->id]);
            }
        });

        return back();
    }

    public function update(Request $request, string $tenantId, string $ticket, SupportTickets $tickets): RedirectResponse
    {
        $this->authorizeDesk();
        $data = $request->validate([
            'priority' => ['sometimes', Rule::in(SupportTicket::PRIORITIES)],
            'category' => ['sometimes', Rule::in(SupportTicket::CATEGORIES)],
            'assigned_staff_id' => ['sometimes', 'nullable', 'uuid', Rule::in(array_keys($this->staffNames()))],
            'closed' => ['sometimes', 'boolean'],
        ]);

        $this->academies->run($tenantId, function () use ($tickets, $ticket, $data) {
            $found = SupportTicket::query()->findOrFail($ticket);
            $found->update(array_intersect_key($data, array_flip(['priority', 'category', 'assigned_staff_id'])));
            if (array_key_exists('closed', $data)) {
                $data['closed'] ? $tickets->close($found) : $tickets->reopen($found);
            }
        });

        return back();
    }

    /** @return array<string, string> staff user id => name */
    private function staffNames(): array
    {
        $ids = PlatformStaff::query()->pluck('user_id');

        return User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    private function authorizeDesk(): void
    {
        abort_unless(Gate::allows('platform.tickets.manage'), 403);
    }
}
