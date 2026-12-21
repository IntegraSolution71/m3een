<?php

namespace App\Modules\Assessments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Http\Controllers\AiQuestionsController;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Assessments\Models\QuestionOption;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Assessments\Services\QuestionBuilder;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A course's question banks and their questions (assessments.manage).
 */
class QuestionBankController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly QuestionBuilder $builder,
    ) {}

    public function store(Request $request, Course $course): RedirectResponse
    {
        $me = $this->authorizeBank($request, $course);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $bank = QuestionBank::query()->create([...$data, 'course_id' => $course->id, 'created_by' => $me]);

        return to_route('manage.banks.show', [$course, $bank])->with('status', 'bank-created');
    }

    public function show(Request $request, Course $course, QuestionBank $bank): Response
    {
        $this->authorizeBank($request, $course, $bank);
        $answered = DB::table('attempt_answers')->whereIn('question_id', $bank->questions()->select('id'))->distinct()->pluck('question_id')->flip();

        return Inertia::render('manage/assessments/bank', [
            'course' => $course->only(['id', 'title']),
            'bank' => $bank->only(['id', 'title', 'description']),
            'questions' => $bank->questions()->with('options')->get()->map(fn (Question $q) => [
                ...self::question($q),
                'answered' => $answered->has($q->id),
            ])->values(),
            'types' => Question::TYPES,
            'topics' => Question::query()->where('course_id', $course->id)->whereNotNull('topic')->distinct()->orderBy('topic')->pluck('topic')->values(),
            'ai' => AiQuestionsController::pageProps($request, $course, $bank),
        ]);
    }

    public function update(Request $request, Course $course, QuestionBank $bank): RedirectResponse
    {
        $this->authorizeBank($request, $course, $bank);
        $bank->update($request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]));

        return back()->with('status', 'bank-saved');
    }

    public function destroy(Request $request, Course $course, QuestionBank $bank): RedirectResponse
    {
        $this->authorizeBank($request, $course, $bank);
        abort_if(Question::withTrashed()->where('bank_id', $bank->id)->exists(), 422, __('Remove the questions of this bank first.'));
        $bank->delete();

        return to_route('manage.assessments.index', $course)->with('status', 'bank-deleted');
    }

    public function storeQuestion(Request $request, Course $course, QuestionBank $bank): RedirectResponse
    {
        $this->authorizeBank($request, $course, $bank);
        $this->builder->create($bank, $request->all());

        return back()->with('status', 'question-added');
    }

    public function updateQuestion(Request $request, Course $course, Question $question): RedirectResponse
    {
        $this->authorizeBank($request, $course);
        abort_unless($question->course_id === $course->id, 404);
        $this->builder->update($question, $request->all());

        return back()->with('status', 'question-saved');
    }

    public function destroyQuestion(Request $request, Course $course, Question $question): RedirectResponse
    {
        $this->authorizeBank($request, $course);
        abort_unless($question->course_id === $course->id, 404);
        $this->builder->delete($question);

        return back()->with('status', 'question-deleted');
    }

    /** @return array<string, mixed> */
    public static function question(Question $q): array
    {
        return [
            'id' => $q->id,
            'type' => $q->type,
            'body' => $q->body,
            'explanation' => $q->explanation,
            'topic' => $q->topic,
            'points' => $q->points,
            'accepted_answers' => $q->accepted_answers ?? [],
            'options' => $q->options->map(fn (QuestionOption $o) => $o->only(['id', 'text', 'is_correct']))->values(),
        ];
    }

    private function authorizeBank(Request $request, Course $course, ?QuestionBank $bank = null): ?string
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_if($bank !== null && $bank->course_id !== $course->id, 404);
        abort_unless($this->access->canManage($me, $course), 403);

        return $me?->id;
    }
}
