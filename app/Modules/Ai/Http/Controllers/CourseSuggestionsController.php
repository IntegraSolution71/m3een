<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Features\CourseSuggestions;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suggested next courses on "My learning", loaded by the page after it
 * shows (JSON), so a slow AI call never holds up the page. Empty when the
 * academy has no AI available.
 */
class CourseSuggestionsController extends Controller
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly AiGateway $ai,
        private readonly CourseSuggestions $suggestions,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $me = $this->access->membership($request->user()->id);
        if ($me === null || ! $this->ai->status()['available']) {
            return response()->json(['suggestions' => []]);
        }

        try {
            $picked = $this->suggestions->for($me, app()->getLocale() === 'en' ? 'en' : 'ar');
        } catch (AiUnavailable|AiFailed) {
            return response()->json(['suggestions' => []]);
        }

        // Courses can change after the suggestions were kept: show only listed ones.
        $courses = Course::query()->listed()->whereIn('id', array_column($picked, 'course_id'))->get()->keyBy('id');
        $out = [];
        foreach ($picked as $p) {
            $course = $courses->get($p['course_id']);
            if ($course !== null) {
                $out[] = ['slug' => $course->slug, 'title' => $course->title, 'cover_url' => $course->coverUrl(), 'reason' => $p['reason']];
            }
        }

        return response()->json(['suggestions' => $out]);
    }
}
