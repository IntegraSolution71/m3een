<?php

namespace App\Modules\Courses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\Subject;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catalogue categories and subjects (courses.publish everywhere in the
 * academy: owners, academy admins).
 */
class CategoryController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeManage($request);

        $list = fn (string $class) => $class::query()->withCount('courses')->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'sort_order']);

        return Inertia::render('manage/courses/categories', [
            'categories' => $list(CourseCategory::class),
            'subjects' => $list(Subject::class),
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $this->authorizeManage($request);
        $class = $this->model($kind);
        $data = $this->validated($request);

        $class::query()->create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($class, $data['name']),
            'sort_order' => $data['sort_order'] ?? ((int) $class::query()->max('sort_order') + 1),
        ]);

        return back()->with('status', 'category-saved');
    }

    public function update(Request $request, string $kind, string $id): RedirectResponse
    {
        $this->authorizeManage($request);
        $record = $this->model($kind)::query()->findOrFail($id);
        $data = $this->validated($request);
        $record->fill(['name' => $data['name'], 'sort_order' => $data['sort_order'] ?? $record->getAttribute('sort_order')])->save();

        return back()->with('status', 'category-saved');
    }

    public function destroy(Request $request, string $kind, string $id): RedirectResponse
    {
        $this->authorizeManage($request);
        // Courses keep working without it (the key is set to null).
        $this->model($kind)::query()->findOrFail($id)->delete();

        return back()->with('status', 'category-deleted');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    /** @return class-string<CourseCategory|Subject> */
    private function model(string $kind): string
    {
        return match ($kind) {
            'categories' => CourseCategory::class,
            'subjects' => Subject::class,
            default => abort(404),
        };
    }

    /** @param class-string<Model> $class */
    private function uniqueSlug(string $class, string $name): string
    {
        $base = Str::limit(trim((string) preg_replace('/[\s\/?#]+/u', '-', mb_strtolower($name)), '-'), 70, '') ?: 'item';
        $slug = $base;

        for ($i = 2; $class::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($this->authorizer->allowsEverywhere($this->context->membershipFor($request->user()->id), 'courses.publish'), 403);
    }
}
