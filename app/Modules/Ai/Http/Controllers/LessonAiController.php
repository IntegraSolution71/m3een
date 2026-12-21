<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Features\LessonSummarizer;
use App\Modules\Ai\Features\LessonTranscripts;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Models\Membership;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A lesson's video transcript and summary (Phase 3, step 6), for staff who
 * can edit the course. Transcripts come from the video provider or are
 * typed in; summaries are AI drafts that staff edit and publish.
 */
class LessonAiController extends Controller
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly LessonTranscripts $transcripts,
        private readonly LessonSummarizer $summarizer,
    ) {}

    /**
     * What the lesson edit page needs.
     *
     * @return array<string, mixed>
     */
    public static function pageProps(Lesson $lesson): array
    {
        $status = app(AiGateway::class)->status();
        $asset = $lesson->media;

        return [
            'available' => $status['available'],
            'reason' => $status['reason'],
            'languages' => LessonTranscripts::LANGUAGES,
            'transcript' => $lesson->transcript,
            'transcript_status' => $lesson->transcript_status,
            'transcript_language' => $lesson->transcript_language,
            'can_transcribe' => $asset !== null && $asset->isReady(),
            'transcribe_credits' => $asset === null ? null : LessonTranscripts::credits($asset),
            'summary' => $lesson->summary,
            'summary_published' => $lesson->summary_published,
            'can_summarise' => mb_strlen(LessonSummarizer::material($lesson)) >= LessonSummarizer::MIN_CHARS,
        ];
    }

    public function requestTranscript(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        $me = $this->authorizeEdit($request, $course, $lesson);
        $data = $request->validate(['language' => ['required', Rule::in(LessonTranscripts::LANGUAGES)]]);
        if ($lesson->transcript_status === 'requested') {
            return back()->with('status', 'transcript-requested');
        }

        try {
            $this->transcripts->request($lesson, $data['language'], $me);
        } catch (AiUnavailable $e) {
            return back()->with('status', "ai-unavailable-{$e->reason}");
        } catch (AiFailed) {
            return back()->with('status', 'transcript-failed');
        }

        return back()->with('status', 'transcript-requested');
    }

    /** Reads the captions again, for when the provider's webhook was missed. */
    public function refreshTranscript(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);

        return back()->with('status', $this->transcripts->refresh($lesson) ? 'transcript-ready' : 'transcript-not-ready');
    }

    /** Staff type or correct the transcript themselves; no AI involved. */
    public function updateTranscript(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);
        $data = $request->validate(['transcript' => ['nullable', 'string', 'max:200000']]);
        $text = trim((string) ($data['transcript'] ?? ''));

        $lesson->forceFill([
            'transcript' => $text === '' ? null : $text,
            'transcript_status' => $text === '' ? null : 'ready',
        ])->save();

        return back()->with('status', 'transcript-saved');
    }

    public function summarise(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        $me = $this->authorizeEdit($request, $course, $lesson);
        if (mb_strlen(LessonSummarizer::material($lesson)) < LessonSummarizer::MIN_CHARS) {
            return back()->withErrors(['summary' => __('This lesson has too little text or transcript to summarise.')]);
        }

        try {
            $this->summarizer->summarise($lesson, $course->title, $me);
        } catch (AiUnavailable $e) {
            return back()->with('status', "ai-unavailable-{$e->reason}");
        } catch (AiFailed) {
            return back()->with('status', 'summary-failed');
        }

        return back()->with('status', 'summary-drafted');
    }

    public function updateSummary(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);
        $data = $request->validate([
            'summary' => ['nullable', 'string', 'max:5000'],
            'published' => ['boolean'],
        ]);
        $text = trim((string) ($data['summary'] ?? ''));

        $lesson->forceFill([
            'summary' => $text === '' ? null : $text,
            'summary_published' => $text !== '' && (bool) ($data['published'] ?? false),
            'summary_updated_at' => CarbonImmutable::now(),
        ])->save();

        return back()->with('status', 'summary-saved');
    }

    private function authorizeEdit(Request $request, Course $course, Lesson $lesson): ?Membership
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canEdit($me, $course), 403);

        return $me;
    }
}
