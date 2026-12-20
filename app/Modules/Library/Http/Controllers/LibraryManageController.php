<?php

namespace App\Modules\Library\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Files\Services\TenantFileStore;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Library\Models\LibraryFile;
use App\Modules\Library\Models\LibraryPost;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Writing the academy's library: articles and resources, their cover and
 * downloads. For people who may change the academy's site or marketing
 * (settings.manage or marketing.manage across the academy).
 */
class LibraryManageController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $this->editor($request);

        return Inertia::render('manage/library/index', [
            'posts' => LibraryPost::query()
                ->withCount('files')
                ->withSum('files', 'downloads')
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn (LibraryPost $p) => [
                    ...$p->only(['id', 'slug', 'kind', 'title', 'status', 'category']),
                    'files_count' => (int) $p->getAttribute('files_count'),
                    'downloads' => (int) $p->getAttribute('files_sum_downloads'),
                    'published_at' => $p->published_at?->toIso8601String(),
                    'updated_at' => $p->updated_at->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->editor($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'kind' => ['required', Rule::in(LibraryPost::KINDS)],
        ]);

        $post = LibraryPost::query()->create([
            ...$data,
            'slug' => $this->uniqueSlug($data['title']),
            'author_membership_id' => $me->id,
        ]);

        return redirect('/manage/library/'.$post->id)->with('status', 'post-created');
    }

    public function edit(Request $request, LibraryPost $post): Response
    {
        $this->editor($request);

        return Inertia::render('manage/library/edit', [
            'post' => [
                ...$post->only(['id', 'kind', 'slug', 'title', 'excerpt', 'body', 'category', 'files_for', 'status']),
                'cover_url' => $post->cover_file_id !== null ? '/library/covers/'.$post->id.'?v='.substr($post->cover_file_id, -8) : null,
                'published_at' => $post->published_at?->toIso8601String(),
            ],
            'files' => $post->files()->with('file:id,size_bytes,original_name')->get()->map(fn (LibraryFile $f) => [
                'id' => $f->id,
                'title' => $f->title,
                'name' => $f->file->original_name,
                'size_bytes' => $f->file->size_bytes,
                'downloads' => $f->downloads,
            ]),
            'categories' => LibraryPost::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'limits' => [
                'fileKb' => config('m3een.courses.file_max_kb'),
                'coverKb' => config('m3een.courses.cover_max_kb'),
                'mimes' => config('m3een.courses.file_mimes'),
            ],
        ]);
    }

    public function update(Request $request, LibraryPost $post): RedirectResponse
    {
        $this->editor($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(LibraryPost::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*$/u', Rule::unique('library_posts', 'slug')->where('tenant_id', $post->tenant_id)->ignore($post->id)],
            'excerpt' => ['nullable', 'string', 'max:400'],
            'body' => ['nullable', 'string', 'max:50000'],
            'category' => ['nullable', 'string', 'max:60'],
            'files_for' => ['required', Rule::in(LibraryPost::FILES_FOR)],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        if ($data['status'] === 'published' && $post->published_at === null) {
            $data['published_at'] = now();
        }
        $data['slug'] = mb_strtolower($data['slug']);
        $post->update($data);

        return back()->with('status', 'post-saved');
    }

    public function destroy(Request $request, LibraryPost $post, TenantFileStore $store): RedirectResponse
    {
        $this->editor($request);

        DB::transaction(function () use ($post, $store) {
            $files = $post->files()->with('file')->get();
            $cover = $post->cover;
            $post->delete();
            foreach ($files as $f) {
                $store->delete($f->file);
            }
            $store->delete($cover);
        });

        return redirect('/manage/library')->with('status', 'post-deleted');
    }

    public function cover(Request $request, LibraryPost $post, TenantFileStore $store): RedirectResponse
    {
        $me = $this->editor($request);
        $upload = $request->validate([
            'file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.config('m3een.courses.cover_max_kb'), 'dimensions:min_width=200,min_height=100,max_width=6000,max_height=6000'],
        ])['file'];

        DB::transaction(function () use ($post, $upload, $store, $me) {
            $previous = $post->cover;
            $file = $store->store($upload, 'library_cover', $me->user_id);
            $post->update(['cover_file_id' => $file->id]);
            $store->delete($previous);
        });

        return back()->with('status', 'cover-uploaded');
    }

    public function addFile(Request $request, LibraryPost $post, TenantFileStore $store): RedirectResponse
    {
        $me = $this->editor($request);
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'file' => ['required', 'file', 'mimes:'.implode(',', (array) config('m3een.courses.file_mimes')), 'max:'.config('m3een.courses.file_max_kb')],
        ]);

        DB::transaction(function () use ($post, $data, $store, $me) {
            $file = $store->store($data['file'], 'library_file', $me->user_id);
            LibraryFile::query()->create([
                'post_id' => $post->id,
                'file_id' => $file->id,
                'title' => ($data['title'] ?? null) ?: Str::limit($data['file']->getClientOriginalName(), 200, ''),
                'position' => (int) $post->files()->max('position') + 1,
            ]);
        });

        return back()->with('status', 'file-added');
    }

    public function removeFile(Request $request, LibraryPost $post, LibraryFile $file, TenantFileStore $store): RedirectResponse
    {
        $this->editor($request);
        abort_unless($file->post_id === $post->id, 404);

        DB::transaction(function () use ($file, $store) {
            $stored = $file->file;
            $file->delete();
            $store->delete($stored);
        });

        return back()->with('status', 'file-removed');
    }

    private function editor(Request $request): Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless(
            $me !== null && ($this->authorizer->allowsEverywhere($me, 'settings.manage') || $this->authorizer->allowsEverywhere($me, 'marketing.manage')),
            403,
        );

        return $me;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'post';
        $base = Str::limit($base, 100, '');
        $slug = $base;
        $n = 2;
        while (LibraryPost::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
