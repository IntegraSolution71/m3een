<?php

namespace App\Modules\Live\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Services\LiveAccess;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Student side: my live sessions, joining one, and watching recordings.
 * The meeting link and passcode are given only to invited students, and
 * only from shortly before the start.
 */
class LiveController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly LiveAccess $access,
        private readonly LiveSessionService $sessions,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);

        $query = $this->access->scopeInvited(LiveSession::query(), $me)
            ->with(['course:id,title', 'classGroup:id,name', 'host.user:id,name'])
            ->where('status', '!=', 'cancelled');

        $upcoming = (clone $query)->whereIn('status', ['scheduled', 'live'])->orderBy('starts_at')->limit(100)->get();
        $past = (clone $query)->where('status', 'ended')->orderByDesc('starts_at')->limit(50)->get();

        return Inertia::render('live/index', [
            'upcoming' => $upcoming->map(fn (LiveSession $s) => $this->row($s)),
            'past' => $past->map(fn (LiveSession $s) => $this->row($s)),
            'canManage' => app(Authorizer::class)->allows($me, 'live.manage'),
        ]);
    }

    public function show(Request $request, LiveSession $session): Response|RedirectResponse
    {
        $me = $this->me($request);

        if (! $this->access->isInvited($me, $session)) {
            abort_unless($this->access->canView($me, $session), 403);

            return redirect()->route('manage.live.show', $session->id);
        }

        $session->load(['course:id,title', 'classGroup:id,name', 'host.user:id,name']);
        $joinable = $session->isJoinable();

        return Inertia::render('live/show', [
            'session' => [
                ...$this->row($session),
                'description' => $session->description,
                'passcode' => $joinable ? $session->passcode_enc : null,
                'recording_passcode' => $session->recording_url !== null ? $session->recording_passcode_enc : null,
            ],
        ]);
    }

    public function join(Request $request, LiveSession $session): HttpResponse
    {
        $me = $this->me($request);
        abort_unless($this->access->isInvited($me, $session), 403);

        if (! $session->isJoinable()) {
            return redirect()->route('live.show', $session->id)->with('status', 'live-not-open');
        }

        return Inertia::location($this->sessions->recordJoin($session, $me));
    }

    /** @return array<string, mixed> */
    private function row(LiveSession $s): array
    {
        return [
            'id' => $s->id,
            'title' => $s->title,
            'course' => $s->course?->title,
            'class' => $s->classGroup?->name,
            'host' => $s->host?->user?->name,
            'starts_at' => $s->starts_at->toIso8601String(),
            'duration_minutes' => $s->duration_minutes,
            'status' => $s->status,
            'joinable' => $s->isJoinable(),
            'opens_at' => $s->starts_at->subMinutes(LiveSession::OPENS_MINUTES_BEFORE)->toIso8601String(),
            'recording_url' => $s->status === 'ended' ? $s->recording_url : null,
        ];
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
