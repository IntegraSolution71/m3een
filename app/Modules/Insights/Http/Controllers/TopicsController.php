<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Courses\Models\Course;
use App\Modules\Insights\Services\TopicMastery;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Weak topics of a course: how the class does on each question topic, and
 * which students are weak where. Course staff (managers and graders) only.
 */
class TopicsController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly TopicMastery $mastery,
    ) {}

    public function show(Request $request, Course $course): Response
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->access->isStaff($me, $course), 403);

        return Inertia::render('manage/courses/topics', [
            'course' => $course->only(['id', 'title']),
            'rules' => ['weak_percent' => TopicMastery::WEAK_PERCENT, 'min_answers' => TopicMastery::MIN_ANSWERS],
            ...$this->mastery->course($course->id),
        ]);
    }
}
