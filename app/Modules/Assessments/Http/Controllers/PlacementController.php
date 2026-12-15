<?php

namespace App\Modules\Assessments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\PlacementResult;
use App\Modules\Assessments\Services\PlacementService;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Services\CourseCards;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public placement test of an academy: anyone with the link takes it
 * and gets suggested courses at once. A visitor's result is remembered in
 * their session and attached to their account when they sign up.
 */
class PlacementController extends Controller
{
    public function __construct(
        private readonly PlacementService $placement,
        private readonly TenantContext $context,
    ) {}

    public function show(string $code): Response
    {
        $test = $this->find($code);

        return Inertia::render('site/placement', [
            'test' => [
                'code' => $test->public_code,
                'title' => $test->title,
                'instructions' => $test->instructions,
            ],
            'questions' => $this->placement->publicQuestions($test),
        ]);
    }

    public function submit(Request $request, string $code): RedirectResponse
    {
        $test = $this->find($code);
        $data = $request->validate([
            'answers' => ['present', 'array', 'max:300'],
            'answers.*' => ['nullable'],
            'answers.*.*' => ['nullable', 'string', 'max:64'],
        ]);
        $answers = array_map(fn ($v) => is_array($v) || $v === null ? $v : mb_substr((string) $v, 0, 500), $data['answers']);

        $member = $this->context->membershipFor($request->user()?->id);
        $result = $this->placement->submit($test, $answers, $member);

        $mine = $request->session()->get(PlacementService::SESSION_KEY, []);
        $request->session()->put(PlacementService::SESSION_KEY, array_slice([...(array) $mine, $result->id], -20));

        return to_route('placement.result', $result);
    }

    public function result(Request $request, PlacementResult $result): Response
    {
        $member = $this->context->membershipFor($request->user()?->id);
        $inSession = in_array($result->id, (array) $request->session()->get(PlacementService::SESSION_KEY, []), true);
        $owned = $member !== null && $result->membership_id === $member->id;
        abort_unless($inSession || $owned, 404);

        if ($member !== null && $result->membership_id === null) {
            $this->placement->claim([$result->id], $member);
        }

        $band = $result->band;
        $ids = $band?->courses()->pluck('courses.id')->all() ?? [];
        $courses = CourseCards::withCardData(Course::query()->whereIn('id', $ids)->where('status', 'published'))->get()
            ->sortBy(fn (Course $c) => array_search($c->id, $ids, true))->values();
        $test = $result->assessment;

        return Inertia::render('site/placement-result', [
            'test' => ['title' => $test->title, 'code' => $test->type === 'placement' && $test->isOpen() ? $test->public_code : null],
            'result' => [
                'percent' => $result->percent,
                'score' => (float) $result->score,
                'max_score' => (float) $result->max_score,
                'taken_at' => $result->created_at->toIso8601String(),
            ],
            'band' => $band === null ? null : ['label' => $band->label, 'message' => $band->message],
            'courses' => CourseCards::cards($courses),
            'signedIn' => $member !== null,
        ]);
    }

    private function find(string $code): Assessment
    {
        $test = Assessment::query()->where('public_code', $code)->where('type', 'placement')->first();
        abort_unless($test !== null && $this->placement->isAvailable($test), 404);

        return $test;
    }
}
