<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Features\LessonSummarizer;
use App\Modules\Ai\Features\QuestionGenerator;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Assessments\Services\QuestionBuilder;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * AI question drafts for a question bank. Drafts live in the teacher's
 * session (per bank, at most 20) until they add each one to the bank or
 * discard them; the bank's own rules apply when a draft is added.
 */
class AiQuestionsController extends Controller
{
    public const int MAX_DRAFTS = 20;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly QuestionGenerator $generator,
        private readonly QuestionBuilder $builder,
    ) {}

    /**
     * What the bank page needs: whether AI can run, the lessons with text,
     * and this teacher's drafts.
     *
     * @return array<string, mixed>
     */
    public static function pageProps(Request $request, Course $course, QuestionBank $bank): array
    {
        $status = app(AiGateway::class)->status();

        return [
            'available' => $status['available'],
            'reason' => $status['reason'],
            'drafts' => array_values($request->session()->get(self::key($bank), [])),
            'lessons' => $status['in_plan'] ? Lesson::query()
                ->where('course_id', $course->id)
                ->where(fn ($q) => $q->where('body', '<>', '')->orWhere('transcript', '<>', ''))
                ->orderBy('position')
                ->get(['id', 'title'])
                ->map(fn (Lesson $l) => ['id' => $l->id, 'title' => $l->title])
                ->values() : [],
        ];
    }

    public function generate(Request $request, Course $course, QuestionBank $bank): RedirectResponse
    {
        $me = $this->authorizeBank($request, $course, $bank);
        $data = $request->validate([
            'lesson_id' => ['nullable', 'uuid', 'required_without:text'],
            'text' => ['nullable', 'string', 'min:200', 'max:'.QuestionGenerator::MAX_SOURCE_CHARS, 'required_without:lesson_id'],
            'count' => ['required', 'integer', 'min:1', 'max:'.QuestionGenerator::MAX_COUNT],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => [Rule::in(QuestionGenerator::TYPES)],
            'language' => ['required', Rule::in(['ar', 'en'])],
            'level' => ['required', Rule::in(QuestionGenerator::LEVELS)],
            'topic' => ['nullable', 'string', 'max:80'],
        ]);

        $material = (string) ($data['text'] ?? '');
        if (! empty($data['lesson_id'])) {
            $lesson = Lesson::query()->where('course_id', $course->id)->whereKey((string) $data['lesson_id'])->firstOrFail();
            // The lesson's text and, when there is one, its video transcript.
            $material = LessonSummarizer::material($lesson);
            if (mb_strlen($material) < 200) {
                throw ValidationException::withMessages(['lesson_id' => __('This lesson has too little text to write questions from.')]);
            }
        }

        try {
            $drafts = $this->generator->generate($course->title, $material, [
                'count' => (int) $data['count'],
                'types' => array_values($data['types']),
                'language' => $data['language'],
                'level' => $data['level'],
                'topic' => $data['topic'] ?? null,
            ], $me);
        } catch (AiUnavailable $e) {
            return back()->with('status', "ai-unavailable-{$e->reason}");
        } catch (AiFailed) {
            return back()->with('status', 'ai-generate-failed');
        }

        if ($drafts === []) {
            return back()->with('status', 'ai-generate-empty');
        }

        $key = self::key($bank);
        $request->session()->put($key, array_slice([...$request->session()->get($key, []), ...$drafts], -self::MAX_DRAFTS));

        return back()->with('status', 'ai-drafts-ready');
    }

    public function accept(Request $request, Course $course, QuestionBank $bank, int $draft): RedirectResponse
    {
        $this->authorizeBank($request, $course, $bank);
        $drafts = $request->session()->get(self::key($bank), []);
        abort_unless(isset($drafts[$draft]), 404);

        // Added as drafted; the teacher can edit it in the bank afterwards.
        $this->builder->create($bank, $drafts[$draft]);

        $this->forget($request, $bank, $draft);

        return back()->with('status', 'question-added');
    }

    public function discard(Request $request, Course $course, QuestionBank $bank, ?int $draft = null): RedirectResponse
    {
        $this->authorizeBank($request, $course, $bank);
        if ($draft === null) {
            $request->session()->forget(self::key($bank));
        } else {
            $this->forget($request, $bank, $draft);
        }

        return back();
    }

    private function forget(Request $request, QuestionBank $bank, int $draft): void
    {
        $drafts = $request->session()->get(self::key($bank), []);
        unset($drafts[$draft]);
        $request->session()->put(self::key($bank), array_values($drafts));
    }

    private static function key(QuestionBank $bank): string
    {
        return "ai_question_drafts.{$bank->tenant_id}.{$bank->id}";
    }

    private function authorizeBank(Request $request, Course $course, QuestionBank $bank): ?Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_if($bank->course_id !== $course->id, 404);
        abort_unless($this->access->canManage($me, $course), 403);

        return $me;
    }
}
