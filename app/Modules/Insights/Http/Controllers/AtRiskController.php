<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Insights\Services\AtRiskStudents;
use App\Modules\Insights\Services\InsightScope;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The at-risk students list. Staff who may see students everywhere get the
 * whole academy; teachers and assistants get the students of the courses
 * their grants cover. The academy's thresholds and parent alerts are a
 * setting (settings.manage).
 */
class AtRiskController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly InsightScope $scope,
        private readonly AtRiskStudents $atRisk,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->context->membershipFor($request->user()->id) ?? abort(403);
        $courseIds = $this->scope->courseIds($me);
        abort_if($courseIds === false, 403);

        $settings = AcademySettings::query()->first();

        return Inertia::render('manage/at-risk', [
            'students' => $this->atRisk->list($courseIds),
            'settings' => [
                'inactive_days' => $settings === null ? AtRiskStudents::DEFAULT_INACTIVE_DAYS : $settings->at_risk_inactive_days,
                'parent_alerts' => $settings !== null && $settings->at_risk_parent_alerts,
            ],
            'rules' => [
                'behind_points' => AtRiskStudents::BEHIND_POINTS,
                'min_students' => AtRiskStudents::MIN_STUDENTS,
                'window_days' => AtRiskStudents::WINDOW_DAYS,
                'absences' => AtRiskStudents::ABSENCES,
            ],
            'canSeeStudent' => $this->authorizer->allows($me, 'students.view') || $this->authorizer->allows($me, 'students.manage'),
            'canChangeSettings' => $this->authorizer->allows($me, 'settings.manage'),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate([
            'inactive_days' => ['required', 'integer', 'min:3', 'max:60'],
            'parent_alerts' => ['required', 'boolean'],
        ]);

        $settings = AcademySettings::current();
        $before = ['at_risk_inactive_days' => $settings->at_risk_inactive_days, 'at_risk_parent_alerts' => $settings->at_risk_parent_alerts];
        $settings->forceFill([
            'at_risk_inactive_days' => (int) $data['inactive_days'],
            'at_risk_parent_alerts' => (bool) $data['parent_alerts'],
        ])->save();
        $this->audit->record('insights.at_risk_settings_changed', $settings, before: $before, after: [
            'at_risk_inactive_days' => $settings->at_risk_inactive_days,
            'at_risk_parent_alerts' => $settings->at_risk_parent_alerts,
        ]);

        return back()->with('status', 'at-risk-settings-saved');
    }
}
