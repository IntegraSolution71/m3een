<?php

namespace App\Modules\People\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Branding\Models\AcademySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The school grades an academy teaches. Empty turns the feature off:
 * sign-up stops asking and the catalogue shows no grade filter. Courses
 * and students keep the grade they had.
 */
class GradeLevelController extends Controller
{
    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate([
            'grades' => ['array', 'max:30'],
            'grades.*' => ['nullable', 'string', 'max:80'],
        ]);

        $grades = array_values(array_unique(array_filter(
            array_map(fn ($g) => trim((string) $g), $data['grades'] ?? []),
            fn (string $g) => $g !== '',
        )));

        $settings = AcademySettings::current();
        $before = $settings->grade_levels;
        $settings->forceFill(['grade_levels' => $grades])->save();
        $audit->record('people.grades_changed', $settings, before: ['grades' => $before], after: ['grades' => $grades]);

        return back()->with('status', 'grades-saved');
    }
}
