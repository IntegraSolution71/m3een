<?php

namespace App\Modules\Ai\Console;

use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Features\ParentWeeklySummary;
use App\Modules\Ai\Models\WeeklySummary;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Services\Audience;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Scheduled weekly: in each academy that turned on AI and parent summaries,
 * writes one note per student with a verified parent and an active course,
 * saves it, and tells the parents. Stops in an academy when its AI credits
 * run out. A student already summarised for the week is skipped, so a rerun
 * costs nothing.
 */
class SendParentSummaries extends Command
{
    protected $signature = 'm3een:parent-summaries';

    protected $description = 'Write the weekly AI summary for parents in academies that turned it on';

    public function handle(DatabaseScope $scope): int
    {
        $rows = DB::select('SELECT tenant_id FROM m3een_tenants_with_active_enrollments()');
        $sent = 0;

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            try {
                $sent += $scope->run($tenant, function () use ($tenant) {
                    $tenant->refresh();

                    return $this->academy($tenant);
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($sent.' weekly summar(ies) written.');

        return self::SUCCESS;
    }

    private function academy(Tenant $tenant): int
    {
        $settings = AcademySettings::current();
        if (! $settings->ai_enabled || ! $settings->ai_parent_summaries || ! app(AiGateway::class)->status()['available']) {
            return 0;
        }

        $summaries = app(ParentWeeklySummary::class);
        $audience = app(Audience::class);
        $notifier = app(Notifier::class);
        $now = CarbonImmutable::now();
        $week = ParentWeeklySummary::weekStart($now)->toDateString();
        $done = WeeklySummary::query()->where('week_start', $week)->pluck('student_membership_id')->flip();

        $students = Membership::query()
            ->whereIn('id', GuardianLink::query()->whereNotNull('verified_at')->select('student_membership_id'))
            ->where('status', 'active')
            ->with('user:id,name')
            ->get();

        $written = 0;
        foreach ($students as $student) {
            if ($done->has($student->id)) {
                continue;
            }
            $parents = $audience->parentsOf([$student->id]);
            $facts = $parents === [] ? null : $summaries->facts($student->id, $now);
            if ($facts === null) {
                continue;
            }

            try {
                $text = $summaries->write($facts, $tenant->default_locale);
            } catch (AiUnavailable) {
                break; // Credits ran out (or AI was turned off): stop for this academy.
            } catch (AiFailed) {
                continue;
            }

            WeeklySummary::query()->create(['student_membership_id' => $student->id, 'week_start' => $week, 'summary' => $text]);
            $notifier->send($parents, 'child_weekly_summary', ['child' => $student->user->name], route('children.show', $student->id, false), messages: false);
            $written++;
        }

        return $written;
    }
}
