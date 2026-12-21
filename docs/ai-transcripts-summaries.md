# Lesson transcripts and AI summaries

Phase 3, step 6. A lesson can hold a **transcript** (the text of what is said in its video) and a **summary**. The
transcript is for staff and for AI: students never see it. AI uses it, with the lesson text, to write the summary
and question drafts. The summary is a draft until staff publish it; students then see it under the lesson.

## Where

Lesson edit page (`manage/courses/{course}/lessons/{lesson}`), card **Transcript and summary** (all lesson types except
file lessons). Staff who can edit the course (`CourseAccess::canEdit`) only.

- **Transcribe the video** (video lessons with a ready video): pick the spoken language (ar, en, fr, de, es, tr) and
  send. The academy must have AI on and credits left. It costs `M3EEN_AI_TRANSCRIBE_CREDITS_PER_MINUTE` credits per
  started minute of video (default 10 = US$0.10 a minute, a **draft** value: Bunny's transcription price is not
  verified yet). Credits are charged when the request is accepted, and a second click while it runs does nothing.
- **Check again**: reads the captions now, for when the webhook was missed.
- The transcript box can also be typed or pasted by hand, which costs nothing and needs no AI.
- **Write a summary with AI** needs at least 200 characters of lesson text plus transcript. The draft fills the
  summary box; staff edit it and tick **Show the summary to students**.

## How transcription works (Bunny Stream)

- Request: `POST https://video.bunnycdn.com/library/{library}/videos/{video}/transcribe` with `sourceLanguage` and
  `targetLanguages` = that language, all AI title/description/chapter options off.
- Bunny's webhook (same `/webhooks/video` URL and signature as video processing) sends status 9 (captions generated)
  or 11 (caption generation failed). The video's own status is not changed by these.
- On status 9 the captions file `https://{BUNNY_STREAM_CDN_HOST}/{video}/captions/{lang}.vtt` is read and turned into
  plain text (timings, cue numbers, tags and repeated lines removed), up to 200,000 characters.
- `BUNNY_STREAM_CDN_HOST` is the library's pull zone host (for example `vz-xxxx.b-cdn.net`). Not verified yet: reading
  captions when the pull zone has token authentication turned on. If that fails, the transcript stays "Transcribing";
  staff can paste the captions by hand. To check in the sandbox run.
- With the fake video provider (local and staging pre-launch), transcription returns two fixed lines.

## Summaries

- Sent: course title, lesson title, lesson text and transcript, with contact details removed (`PromptScrubber`), cut
  at the question generator's limit. No student data.
- The model writes in the material's language: one opening sentence, 3 to 8 bullet points, one "Remember:" line.
- A new AI summary replaces the box and goes back to draft (not shown) until published again.
- Cost estimate (Sonnet 5.5, low effort): a lesson of about 5,000 input tokens and 400 output tokens = 5,000 × 2 / 1M +
  400 × 10 / 1M = US$0.014, about 1.4 credits.

## Also

- AI question drafts (step 4) now also list lessons that have only a transcript, and use text plus transcript.

## Code

- Migration `2026_12_21_130000_add_lesson_transcripts_and_summaries` (lessons: `transcript`, `transcript_status`,
  `transcript_language`, `transcript_requested_at`, `summary`, `summary_published`, `summary_updated_at`).
- `App\Modules\Ai\Features\LessonTranscripts`, `LessonSummarizer`; `AiGateway::charge()` logs a fixed-price use.
- `VideoProvider::requestTranscript()` / `fetchCaptions()`; `parseWebhook()` can return a `captions` event.
- `App\Modules\Ai\Http\Controllers\LessonAiController` (routes `manage.lessons.transcript.*`,
  `manage.lessons.summary.*`); `resources/js/components/courses/lesson-ai.tsx`; summary on `learn/lesson.tsx`.
- Tests: `tests/Feature/Ai/AiLessonTranscriptsTest.php`.
