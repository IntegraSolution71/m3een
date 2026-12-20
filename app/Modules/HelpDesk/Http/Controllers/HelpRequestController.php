<?php

namespace App\Modules\HelpDesk\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HelpDesk\Models\HelpRequest;
use App\Modules\HelpDesk\Models\HelpRequestMessage;
use App\Modules\HelpDesk\Services\HelpDesk;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The contact form on the academy's site, and the conversation it starts,
 * as the person who wrote sees it: from the private link e-mailed to them,
 * or under /help when they are a member of the academy.
 */
class HelpRequestController extends Controller
{
    public function __construct(
        private readonly HelpDesk $desk,
        private readonly TenantContext $context,
    ) {}

    public function send(Request $request): RedirectResponse
    {
        // A field people cannot see: bots that fill it get a polite answer
        // and nothing is saved.
        if (filled($request->input('website'))) {
            return back()->with('status', 'help-request-sent');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+() \-]{6,40}$/'],
            'category' => ['required', Rule::in(HelpRequest::CATEGORIES)],
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $member = $this->context->membershipFor($request->user()?->id);
        [$help, $token] = $this->desk->open([
            'name' => (string) $data['name'],
            'email' => (string) $data['email'],
            'phone' => filled($data['phone'] ?? null) ? (string) $data['phone'] : null,
            'category' => (string) $data['category'],
            'subject' => (string) $data['subject'],
            'body' => (string) $data['body'],
        ], $member);

        return redirect($member !== null ? '/help/'.$help->id : '/help/'.$help->id.'/'.$token)
            ->with('status', 'help-request-sent');
    }

    /** A member's own requests to this academy. */
    public function index(Request $request): Response
    {
        $me = $this->context->membershipFor($request->user()->id) ?? abort(403);

        return Inertia::render('help/index', [
            'requests' => HelpRequest::query()
                ->where('membership_id', $me->id)
                ->orderByDesc('last_message_at')
                ->limit(100)
                ->get()
                ->map(fn (HelpRequest $h) => [
                    ...$h->only(['id', 'reference', 'subject', 'status', 'category']),
                    'last_message_at' => $h->last_message_at->toIso8601String(),
                ]),
        ]);
    }

    public function show(Request $request, HelpRequest $help): Response
    {
        $this->authorizeMember($request, $help);

        return $this->conversation('help/show', $help, '/help/'.$help->id.'/reply');
    }

    public function reply(Request $request, HelpRequest $help): RedirectResponse
    {
        $this->authorizeMember($request, $help);
        $this->desk->requesterReply($help, $this->body($request));

        return back()->with('status', 'help-reply-sent');
    }

    public function showWithLink(HelpRequest $help, string $token): Response
    {
        abort_unless($help->tokenMatches($token), 404);

        return $this->conversation('site/help-request', $help, '/help/'.$help->id.'/'.$token.'/reply');
    }

    public function replyWithLink(Request $request, HelpRequest $help, string $token): RedirectResponse
    {
        abort_unless($help->tokenMatches($token), 404);
        $this->desk->requesterReply($help, $this->body($request));

        return back()->with('status', 'help-reply-sent');
    }

    private function authorizeMember(Request $request, HelpRequest $help): void
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($me !== null && $help->membership_id === $me->id, 404);
    }

    private function body(Request $request): string
    {
        return $request->validate(['body' => ['required', 'string', 'min:1', 'max:5000']])['body'];
    }

    private function conversation(string $page, HelpRequest $help, string $replyUrl): Response
    {
        return Inertia::render($page, [
            'request' => [
                ...$help->only(['id', 'reference', 'subject', 'status', 'category', 'name']),
                'created_at' => $help->created_at->toIso8601String(),
            ],
            'messages' => $help->messages()
                ->where('internal', false)
                ->get()
                ->map(fn (HelpRequestMessage $m) => [
                    'id' => $m->id,
                    'by_staff' => $m->by_staff,
                    'body' => $m->body,
                    'created_at' => $m->created_at->toIso8601String(),
                ]),
            'replyUrl' => $replyUrl,
        ]);
    }
}
