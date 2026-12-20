<?php

namespace App\Modules\HelpDesk\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HelpDesk\Models\HelpRequest;
use App\Modules\HelpDesk\Models\HelpRequestMessage;
use App\Modules\HelpDesk\Services\HelpDesk;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff side of the help desk: the inbox of contact-form requests,
 * replies, internal notes, assignee and status.
 */
class HelpDeskController extends Controller
{
    public function __construct(
        private readonly HelpDesk $desk,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->staff($request);
        $status = $request->string('status')->toString();
        $status = in_array($status, [...HelpRequest::STATUSES, 'all', 'mine'], true) ? $status : HelpRequest::OPEN;

        $requests = HelpRequest::query()
            ->when(in_array($status, HelpRequest::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($status === 'mine', fn ($q) => $q->where('assigned_to', $me->id)->where('status', '!=', HelpRequest::CLOSED))
            ->with('assignee.user:id,name')
            ->withCount(['messages' => fn ($q) => $q->where('internal', false)])
            ->orderBy('last_message_at', $status === HelpRequest::OPEN ? 'asc' : 'desc')
            ->limit(200)
            ->get();

        return Inertia::render('manage/help-desk/index', [
            'requests' => $requests->map(fn (HelpRequest $h) => [
                ...$h->only(['id', 'reference', 'name', 'email', 'subject', 'category', 'status']),
                'assignee' => $h->assignee?->user->name,
                'messages_count' => (int) $h->getAttribute('messages_count'),
                'last_message_at' => $h->last_message_at->toIso8601String(),
            ])->values(),
            'status' => $status,
            'counts' => [
                'open' => HelpRequest::query()->where('status', HelpRequest::OPEN)->count(),
                'mine' => HelpRequest::query()->where('assigned_to', $me->id)->where('status', '!=', HelpRequest::CLOSED)->count(),
            ],
        ]);
    }

    public function show(Request $request, HelpRequest $help): Response
    {
        $this->staff($request);
        $help->loadMissing('membership.user:id,name');

        return Inertia::render('manage/help-desk/show', [
            'request' => [
                ...$help->only(['id', 'reference', 'name', 'email', 'phone', 'subject', 'category', 'status', 'assigned_to']),
                'is_member' => $help->membership_id !== null,
                'created_at' => $help->created_at->toIso8601String(),
            ],
            'messages' => $help->messages()->with('author.user:id,name')->get()->map(fn (HelpRequestMessage $m) => [
                'id' => $m->id,
                'by_staff' => $m->by_staff,
                'internal' => $m->internal,
                'author' => $m->by_staff ? $m->author?->user->name : $help->name,
                'body' => $m->body,
                'created_at' => $m->created_at->toIso8601String(),
            ]),
            'staff' => Membership::query()->whereIn('id', $this->desk->staffIds())->with('user:id,name')->get()
                ->map(fn (Membership $m) => ['id' => $m->id, 'name' => $m->user->name])
                ->sortBy('name')->values(),
        ]);
    }

    public function reply(Request $request, HelpRequest $help): RedirectResponse
    {
        $me = $this->staff($request);
        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:5000'],
            'internal' => ['sometimes', 'boolean'],
        ]);
        $internal = (bool) ($data['internal'] ?? false);

        $this->desk->staffReply($help, $me, $data['body'], $internal);

        return back()->with('status', $internal ? 'help-note-added' : 'help-reply-sent');
    }

    public function update(Request $request, HelpRequest $help): RedirectResponse
    {
        $this->staff($request);
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(HelpRequest::STATUSES)],
            'assigned_to' => ['sometimes', 'nullable', 'uuid', Rule::in($this->desk->staffIds())],
        ]);

        if (array_key_exists('status', $data)) {
            $data['closed_at'] = $data['status'] === HelpRequest::CLOSED ? now() : null;
        }
        $help->update($data);

        return back()->with('status', 'help-request-updated');
    }

    private function staff(Request $request): Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($me !== null && $this->desk->isStaff($me), 403);

        return $me;
    }
}
