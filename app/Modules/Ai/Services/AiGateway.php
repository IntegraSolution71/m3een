<?php

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Billing\Services\UsageMeter;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Models\Membership;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The only way M3een's features reach the AI model, for the academy in
 * scope. Before a call it checks, in order: a provider is configured, the
 * plan includes AI features, the academy turned them on, it has credits
 * left this month, and (for study-assistant questions) the student is
 * under the academy's daily cap. After the call it logs the tokens and the
 * credits in ai_requests (never the prompt or the answer).
 *
 * A call may take the academy a little past its monthly credits: the
 * check is "any credit left", because a reply's size is known only after.
 */
class AiGateway
{
    public const string STUDENT_FEATURE = 'study_assistant';

    public function __construct(
        private readonly AiProvider $provider,
        private readonly Entitlements $entitlements,
        private readonly UsageMeter $usage,
        private readonly AiCredits $credits,
    ) {}

    /**
     * Where the academy stands, for settings pages and for hiding buttons.
     *
     * @return array{available: bool, reason: string|null, configured: bool, in_plan: bool, enabled: bool, credits_limit: int|null, credits_used: int, credits_left: int|null, student_daily_cap: int}
     */
    public function status(): array
    {
        $settings = AcademySettings::current();
        $limit = $this->entitlements->limit('ai_credits_per_month');
        $used = $this->usage->usage('ai_credits_per_month');
        $status = [
            'configured' => $this->provider->configured(),
            'in_plan' => $this->entitlements->allows('ai_features'),
            'enabled' => $settings->ai_enabled,
            'credits_limit' => $limit,
            'credits_used' => $used,
            'credits_left' => $limit === null ? null : max(0, $limit - $used),
            'student_daily_cap' => $settings->ai_student_daily_cap,
        ];

        $reason = match (true) {
            ! $status['configured'] => 'not_configured',
            ! $status['in_plan'] => 'not_in_plan',
            ! $status['enabled'] => 'turned_off',
            $limit !== null && $this->monthCredits() >= $limit => 'no_credits',
            default => null,
        };

        return ['available' => $reason === null, 'reason' => $reason, ...$status];
    }

    /** @throws AiUnavailable */
    public function ensureAvailable(string $feature, ?Membership $by = null): void
    {
        $status = $this->status();
        if ($status['reason'] !== null) {
            throw new AiUnavailable($status['reason']);
        }

        if ($feature === self::STUDENT_FEATURE && $by !== null && $this->questionsToday($by) >= $status['student_daily_cap']) {
            throw new AiUnavailable('daily_cap');
        }
    }

    /**
     * @throws AiUnavailable when the feature cannot run now
     * @throws AiFailed when the provider failed (logged, no credits)
     */
    public function run(string $feature, AiPrompt $prompt, ?Membership $by = null): AiReply
    {
        if (! in_array($feature, AiRequest::FEATURES, true)) {
            throw new InvalidArgumentException("Unknown AI feature {$feature}");
        }

        $this->ensureAvailable($feature, $by);

        $started = hrtime(true);
        try {
            $reply = $this->provider->complete($prompt);
        } catch (AiFailed $e) {
            $this->log($feature, $by, $prompt->model(), 'error', $started, error: $e->reason);
            throw $e;
        }

        $this->log($feature, $by, $reply->model, $reply->refused ? 'refused' : 'ok', $started, $reply);

        return $reply;
    }

    /**
     * Logs a paid service that is not a model call (video transcription),
     * after checking the academy may use AI. The caller runs the service
     * between ensureAvailable() and this.
     */
    public function charge(string $feature, float $credits, string $service, ?Membership $by = null): void
    {
        if (! in_array($feature, AiRequest::FEATURES, true)) {
            throw new InvalidArgumentException("Unknown AI feature {$feature}");
        }

        AiRequest::query()->create([
            'membership_id' => $by?->id,
            'feature' => $feature,
            'model' => mb_substr($service, 0, 64),
            'status' => 'ok',
            'credits' => max(0.0, $credits),
        ]);
    }

    /** Study-assistant questions this student asked today (failed calls not counted). */
    public function questionsToday(Membership $student): int
    {
        return AiRequest::query()
            ->where('membership_id', $student->id)
            ->where('feature', self::STUDENT_FEATURE)
            ->where('status', '<>', 'error')
            ->where('created_at', '>=', CarbonImmutable::now()->startOfDay())
            ->count();
    }

    private function monthCredits(): float
    {
        return (float) AiRequest::query()
            ->where('created_at', '>=', CarbonImmutable::now()->startOfMonth())
            ->sum('credits');
    }

    private function log(string $feature, ?Membership $by, string $model, string $status, int|float $started, ?AiReply $reply = null, ?string $error = null): void
    {
        AiRequest::query()->create([
            'membership_id' => $by?->id,
            'feature' => $feature,
            'model' => mb_substr($model, 0, 64),
            'status' => $status,
            'error' => $error,
            'input_tokens' => $reply->inputTokens ?? 0,
            'output_tokens' => $reply->outputTokens ?? 0,
            'cache_read_tokens' => $reply->cacheReadTokens ?? 0,
            'cache_write_tokens' => $reply->cacheWriteTokens ?? 0,
            'credits' => $reply === null ? 0 : $this->credits->of($reply),
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);
    }
}
