<?php

namespace App\Modules\Insights\Console;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Insights\Services\AtRiskStudents;
use App\Modules\Notifications\Services\Audience;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Scheduled weekly: in each academy with active students, tells the owner
 * how many students are at risk, and each teacher how many of their own
 * courses' students are; where the academy turned parent alerts on, tells
 * each verified parent which of their children is at risk. The academy
 * list comes from a SECURITY DEFINER function returning ids only; each
 * academy is then handled in its own scope.
 */
class SendAtRiskDigest extends Command
{
    protected $signature = 'm3een:at-risk-digest';

    protected $description = 'Send the weekly at-risk students digest to owners, teachers and (if enabled) parents';

    public function handle(DatabaseScope $scope, AtRiskStudents $atRisk, Audience $audience, Notifier $notifier): int
    {
        $rows = DB::select('SELECT tenant_id FROM m3een_tenants_with_active_enrollments()');
        $sent = 0;

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            try {
                $sent += $scope->run($tenant, fn () => $this->digest($atRisk, $audience, $notifier));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($sent.' at-risk notification(s) sent.');

        return self::SUCCESS;
    }

    private function digest(AtRiskStudents $atRisk, Audience $audience, Notifier $notifier): int
    {
        $list = $atRisk->list(null);
        if ($list === []) {
            return 0;
        }

        $url = route('manage.at-risk.index', [], false);
        $sent = $notifier->send($audience->withRoles(['owner']), 'weekly_at_risk', ['count' => count($list)], $url);

        $perCourse = [];
        foreach ($list as $student) {
            foreach ($student['courses'] as $course) {
                $perCourse[$course['course_id']][$student['membership_id']] = true;
            }
        }

        $perTeacher = [];
        foreach (CourseInstructor::query()->whereIn('course_id', array_keys($perCourse))->get(['course_id', 'membership_id']) as $i) {
            $perTeacher[$i->membership_id] = ($perTeacher[$i->membership_id] ?? []) + $perCourse[$i->course_id];
        }
        $owners = $audience->withRoles(['owner']);
        foreach ($perTeacher as $teacherId => $students) {
            if (in_array($teacherId, $owners, true)) {
                continue;
            }
            $sent += $notifier->send($audience->active([(string) $teacherId]), 'weekly_at_risk', ['count' => count($students)], $url);
        }

        if (AcademySettings::query()->value('at_risk_parent_alerts')) {
            foreach ($list as $student) {
                $parents = $audience->parentsOf([$student['membership_id']]);
                $sent += $notifier->send($parents, 'child_at_risk', ['child' => $student['name']], route('children.show', $student['membership_id'], false));
            }
        }

        return $sent;
    }
}
