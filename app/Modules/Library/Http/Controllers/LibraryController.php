<?php

namespace App\Modules\Library\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Library\Models\LibraryFile;
use App\Modules\Library\Models\LibraryPost;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The academy's public library: articles and downloadable resources.
 * Drafts are not found. A post's files are open to everyone, or only to
 * signed-in members of the academy, as the academy chose.
 */
class LibraryController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): Response
    {
        $kind = in_array($request->query('kind'), LibraryPost::KINDS, true) ? (string) $request->query('kind') : null;
        $category = $request->string('category')->limit(60, '')->toString() ?: null;
        $q = $request->string('q')->squish()->limit(80, '')->toString();

        $posts = LibraryPost::query()->published()
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind))
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $query->where(fn ($w) => $w->where('title', 'ilike', $like)->orWhere('excerpt', 'ilike', $like));
            })
            ->withCount('files')
            ->orderByDesc('published_at')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('site/library', [
            'posts' => $posts->through(fn (LibraryPost $p) => $this->card($p)),
            'categories' => LibraryPost::query()->published()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'filters' => ['kind' => $kind, 'category' => $category, 'q' => $q],
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $post = LibraryPost::query()->published()->where('slug', $slug)->firstOrFail();
        $member = $this->context->membershipFor($request->user()?->id) !== null;
        $open = $post->files_for === 'everyone' || $member;

        return Inertia::render('site/library-post', [
            'post' => [
                ...$this->card($post),
                'body' => $post->body,
                'author' => $post->author?->user->name,
                'files_for' => $post->files_for,
            ],
            'files' => $post->files()->with('file:id,mime,size_bytes,original_name')->get()->map(fn (LibraryFile $f) => [
                'id' => $f->id,
                'title' => $f->title,
                'size_bytes' => $f->file->size_bytes,
                'extension' => strtolower(pathinfo((string) $f->file->original_name, PATHINFO_EXTENSION)) ?: null,
                'url' => $open ? '/library/files/'.$f->id : null,
            ]),
            'filesLocked' => ! $open,
            'related' => LibraryPost::query()->published()
                ->whereKeyNot($post->id)
                ->where('kind', $post->kind)
                ->orderByDesc('published_at')
                ->limit(3)
                ->get()
                ->map(fn (LibraryPost $p) => $this->card($p)),
        ]);
    }

    public function download(Request $request, LibraryFile $file): StreamedResponse
    {
        $post = $file->post;
        abort_unless($post->isPublished(), 404);
        abort_if($post->files_for === 'members' && $this->context->membershipFor($request->user()?->id) === null, 403);

        $stored = $file->file;
        $disk = Storage::disk($stored->disk);
        abort_unless($disk->exists($stored->storage_key), 404);
        LibraryFile::query()->whereKey($file->id)->increment('downloads');

        return $disk->download($stored->storage_key, $stored->original_name ?: basename($stored->storage_key), [
            'Content-Type' => $stored->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function cover(LibraryPost $post): StreamedResponse
    {
        abort_unless($post->isPublished(), 404);
        $stored = $post->cover ?? abort(404);
        $disk = Storage::disk($stored->disk);
        abort_unless($disk->exists($stored->storage_key), 404);

        return $disk->response($stored->storage_key, null, [
            'Content-Type' => $stored->mime,
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /** @return array<string, mixed> */
    private function card(LibraryPost $p): array
    {
        return [
            ...$p->only(['id', 'slug', 'kind', 'title', 'excerpt', 'category']),
            'published_at' => $p->published_at?->toIso8601String(),
            'cover_url' => $p->cover_file_id !== null ? '/library/covers/'.$p->id.'?v='.substr($p->cover_file_id, -8) : null,
            'files_count' => (int) ($p->getAttribute('files_count') ?? 0),
        ];
    }
}
