<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Audit\AuditLogger;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's AI settings (settings.manage): turning AI features on,
 * the students' daily question cap, this month's credits by feature, and
 * a one-line test call.
 */
class AiSettingsController extends Controller
{
    public function __construct(
        private readonly AiGateway $ai,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function index(): Response
    {
        abort_unless(Gate::allows('settings.manage'), 403);

        $usage = DB::table('ai_requests')
            ->where('created_at', '>=', CarbonImmutable::now()->startOfMonth())
            ->groupBy('feature')
            ->selectRaw('feature, count(*) AS calls, sum(credits) AS credits')
            ->orderBy('feature')
            ->get()
            ->map(fn ($row) => ['feature' => (string) $row->feature, 'calls' => (int) $row->calls, 'credits' => round((float) $row->credits, 2)])
            ->values();

        return Inertia::render('manage/ai', [
            'status' => $this->ai->status(),
            'usage' => $usage,
            'parentSummaries' => AcademySettings::current()->ai_parent_summaries,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'student_daily_cap' => ['required', 'integer', 'min:0', 'max:200'],
            'parent_summaries' => ['boolean'],
        ]);

        $settings = AcademySettings::current();
        $before = ['ai_enabled' => $settings->ai_enabled, 'ai_student_daily_cap' => $settings->ai_student_daily_cap, 'ai_parent_summaries' => $settings->ai_parent_summaries];
        $settings->forceFill([
            'ai_enabled' => (bool) $data['enabled'],
            'ai_student_daily_cap' => (int) $data['student_daily_cap'],
            'ai_parent_summaries' => (bool) ($data['parent_summaries'] ?? false),
        ])->save();
        $this->audit->record('ai.settings_changed', $settings, before: $before, after: [
            'ai_enabled' => $settings->ai_enabled,
            'ai_student_daily_cap' => $settings->ai_student_daily_cap,
            'ai_parent_summaries' => $settings->ai_parent_summaries,
        ]);

        return back()->with('status', 'ai-settings-saved');
    }

    /** A tiny call on the fast model, to check AI works for this academy. */
    public function test(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $me = $this->context->membershipFor($request->user()->id);

        try {
            $reply = $this->ai->run('test', AiPrompt::ask(
                'You check that a connection works. Reply with the single word OK.',
                'Connection check.',
                tier: 'fast',
                maxTokens: 16,
            ), $me);
        } catch (AiUnavailable $e) {
            return back()->with('status', "ai-unavailable-{$e->reason}");
        } catch (AiFailed) {
            return back()->with('status', 'ai-test-failed');
        }

        return back()->with('status', $reply->refused ? 'ai-test-failed' : 'ai-test-ok');
    }
}
