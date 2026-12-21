<?php

namespace App\Modules\Courses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Http\Controllers\LessonAiController;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonResource;
use App\Modules\Courses\Models\MediaAsset;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Courses\Services\MediaService;
use App\Modules\Files\Services\TenantFileStore;
use App\Support\Embed\LessonEmbed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editing one lesson: its content (text, video or file), preview and drip
 * settings, publishing, and downloadable resources.
 */
class LessonController extends Controller
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly MediaService $media,
    ) {}

    public function edit(Request $request, Course $course, Lesson $lesson): Response
    {
        $this->authorizeEdit($request, $course, $lesson);
        $lesson->load(['media', 'file', 'resources.file']);

        return Inertia::render('manage/lessons/edit', [
            'course' => $course->only(['id', 'title', 'slug']),
            'sections' => $course->sections()->get(['id', 'title']),
            'lesson' => [
                ...$lesson->only(['id', 'section_id', 'title', 'type', 'body', 'is_preview', 'drip_after_days', 'duration_seconds', 'status', 'embed_url']),
                'embed_src' => LessonEmbed::from($lesson->embed_url),
                'video' => $lesson->media === null ? null : [
                    'id' => $lesson->media->id,
                    'title' => $lesson->media->title,
                    'status' => $lesson->media->status,
                    'duration_seconds' => $lesson->media->duration_seconds,
                    'playback_url' => $this->media->playbackUrl($lesson->media),
                ],
                'file' => $lesson->file === null ? null : [
                    'name' => $lesson->file->original_name,
                    'size_bytes' => $lesson->file->size_bytes,
                    'url' => route('learn.files.show', $lesson->file, false),
                ],
                'resources' => $lesson->resources->map(fn (LessonResource $r) => [
                    'id' => $r->id,
                    'title' => $r->title,
                    'size_bytes' => $r->file->size_bytes,
                    'url' => route('learn.files.show', $r->file_id, false),
                ]),
            ],
            'ai' => LessonAiController::pageProps($lesson),
            'learnUrl' => route('learn.lesson', ['course' => $course->slug, 'lesson' => $lesson->id], false),
            'limits' => [
                'fileKb' => config('m3een.courses.file_max_kb'),
                'fileTypes' => config('m3een.courses.file_mimes'),
            ],
        ]);
    }

    public function update(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'section_id' => ['required', 'uuid', Rule::exists('course_sections', 'id')->where('course_id', $course->id)],
            'body' => ['nullable', 'string', 'max:50000'],
            'is_preview' => ['boolean'],
            'drip_after_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'embed_url' => [$lesson->type === 'embed' ? 'nullable' : 'prohibited', 'string', 'max:500',
                fn (string $attribute, mixed $value, \Closure $fail) => LessonEmbed::from(is_string($value) ? $value : null) === null
                    ? $fail(__('This address cannot be shown in a lesson. Use a share link from one of the listed services.'))
                    : null,
            ],
        ]);

        if ($lesson->type === 'embed') {
            $lesson->embed_url = ($data['embed_url'] ?? null) ?: null;
        }

        if ($data['status'] === 'published' && ! $this->hasContent($lesson, $data['body'] ?? null)) {
            return back()->withErrors(['status' => __('Add the lesson content before publishing it.')]);
        }

        $lesson->fill([
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'is_preview' => (bool) ($data['is_preview'] ?? false),
            'drip_after_days' => $data['drip_after_days'] ?? null,
            'status' => $data['status'],
        ]);

        if ($lesson->section_id !== $data['section_id']) {
            $lesson->section_id = $data['section_id'];
            $lesson->position = (int) Lesson::query()->where('section_id', $data['section_id'])->max('position') + 1;
        }

        if (array_key_exists('duration_minutes', $data)) {
            $lesson->duration_seconds = $data['duration_minutes'] === null ? $lesson->media?->duration_seconds : (int) $data['duration_minutes'] * 60;
        }

        $lesson->save();

        return back()->with('status', 'lesson-saved');
    }

    public function destroy(Request $request, Course $course, Lesson $lesson, TenantFileStore $files): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);

        DB::transaction(function () use ($lesson, $files) {
            $lesson->load(['file', 'resources.file']);
            $file = $lesson->file;
            $resourceFiles = $lesson->resources->map->file;
            $lesson->delete();
            $files->delete($file);
            $resourceFiles->each(fn ($f) => $files->delete($f));
        });

        return redirect()->route('manage.courses.edit', $course)->with('status', 'lesson-deleted');
    }

    /** The main file of a file lesson. */
    public function uploadFile(Request $request, Course $course, Lesson $lesson, TenantFileStore $files): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);
        abort_unless($lesson->type === 'file', 422);
        $upload = $request->validate(['file' => $this->fileRules()])['file'];

        DB::transaction(function () use ($lesson, $upload, $files, $request) {
            $previous = $lesson->file;
            $file = $files->store($upload, 'lesson_file', $request->user()->id);
            $lesson->forceFill(['file_id' => $file->id])->save();
            $files->delete($previous);
        });

        return back()->with('status', 'file-uploaded');
    }

    public function addResource(Request $request, Course $course, Lesson $lesson, TenantFileStore $files): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'file' => $this->fileRules(),
        ]);

        DB::transaction(function () use ($lesson, $data, $files, $request) {
            $file = $files->store($data['file'], 'lesson_resource', $request->user()->id);
            $lesson->resources()->create([
                'file_id' => $file->id,
                'title' => ($data['title'] ?? null) ?: $data['file']->getClientOriginalName(),
            ]);
        });

        return back()->with('status', 'resource-added');
    }

    public function removeResource(Request $request, Course $course, Lesson $lesson, LessonResource $resource, TenantFileStore $files): RedirectResponse
    {
        $this->authorizeEdit($request, $course, $lesson);
        abort_unless($resource->lesson_id === $lesson->id, 404);

        DB::transaction(function () use ($resource, $files) {
            $file = $resource->file;
            $resource->delete();
            $files->delete($file);
        });

        return back()->with('status', 'resource-removed');
    }

    /**
     * Creates the video at the provider and returns the upload ticket the
     * browser uses to send the file straight to the provider.
     */
    public function startVideo(Request $request, Course $course, Lesson $lesson): JsonResponse
    {
        $this->authorizeEdit($request, $course, $lesson);
        abort_unless($lesson->type === 'video', 422);
        abort_unless($this->access->can($this->access->membership($request->user()->id), 'media.upload', $course), 403);

        $data = $request->validate(['title' => ['nullable', 'string', 'max:200']]);

        $result = DB::transaction(function () use ($lesson, $data, $request) {
            $result = $this->media->startUpload($data['title'] ?? $lesson->title, $request->user()->id);
            $lesson->forceFill(['media_asset_id' => $result['asset']->id])->save();

            return $result;
        });

        return response()->json([
            'media_asset_id' => $result['asset']->id,
            'upload' => $result['upload'],
        ], 201);
    }

    /** The browser reports that its upload finished; ask the provider. */
    public function refreshVideo(Request $request, Course $course, Lesson $lesson): JsonResponse
    {
        $this->authorizeEdit($request, $course, $lesson);
        $asset = $lesson->media ?? abort(404);

        $asset = $this->media->refresh($asset);

        if ($asset->isReady() && $asset->duration_seconds !== null && $lesson->duration_seconds === null) {
            $lesson->forceFill(['duration_seconds' => $asset->duration_seconds])->save();
        }

        return response()->json(['status' => $asset->status, 'duration_seconds' => $asset->duration_seconds]);
    }

    private function hasContent(Lesson $lesson, ?string $body): bool
    {
        return match ($lesson->type) {
            'text' => trim((string) $body) !== '',
            'video' => $lesson->media_asset_id !== null && MediaAsset::query()->whereKey($lesson->media_asset_id)->where('status', '!=', MediaAsset::STATUS_FAILED)->exists(),
            'file' => $lesson->file_id !== null,
            'embed' => LessonEmbed::from($lesson->embed_url) !== null,
            default => false,
        };
    }

    /** @return list<mixed> */
    private function fileRules(): array
    {
        return ['required', 'file', 'mimes:'.implode(',', (array) config('m3een.courses.file_mimes')), 'max:'.config('m3een.courses.file_max_kb')];
    }

    private function authorizeEdit(Request $request, Course $course, Lesson $lesson): void
    {
        abort_unless($lesson->course_id === $course->id, 404);
        abort_unless($this->access->canEdit($this->access->membership($request->user()->id), $course), 403);
    }
}
