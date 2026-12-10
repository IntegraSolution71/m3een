<?php

namespace App\Modules\Certificates\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateTemplate;
use App\Modules\Certificates\Services\CertificateService;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Certificate templates are part of the academy's branding
 * (settings.manage). The page also lists recently issued certificates.
 */
class CertificateTemplateController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeManage($request);

        return Inertia::render('manage/certificates/index', [
            'templates' => CertificateTemplate::query()->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (CertificateTemplate $t) => $t->only(['id', 'name', 'heading', 'body', 'signature_name', 'signature_title', 'accent_color', 'locale', 'is_default'])),
            'builtIn' => ['ar' => CertificateService::builtIn('ar'), 'en' => CertificateService::builtIn('en')],
            'issued' => Certificate::query()->orderByDesc('issued_at')->limit(100)->get()->map(fn (Certificate $c) => [
                'serial' => $c->serial,
                'student_name' => $c->student_name,
                'course_title' => $c->course_title,
                'issued_at' => $c->issued_at->toIso8601String(),
                'valid' => $c->isValid(),
                'url' => $c->url(),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $first = ! CertificateTemplate::query()->exists();
            if ($data['is_default'] ?? false) {
                CertificateTemplate::query()->where('is_default', true)->update(['is_default' => false]);
            }
            CertificateTemplate::query()->create([...$data, 'is_default' => $first || ($data['is_default'] ?? false)]);
        });

        return back()->with('status', 'template-saved');
    }

    public function update(Request $request, CertificateTemplate $template): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $this->validated($request);

        DB::transaction(function () use ($template, $data) {
            if (($data['is_default'] ?? false) && ! $template->is_default) {
                CertificateTemplate::query()->where('is_default', true)->update(['is_default' => false]);
            }
            $template->update([...$data, 'is_default' => $template->is_default || ($data['is_default'] ?? false)]);
        });

        return back()->with('status', 'template-saved');
    }

    public function destroy(Request $request, CertificateTemplate $template): RedirectResponse
    {
        $this->authorizeManage($request);
        $template->delete();

        return back()->with('status', 'template-deleted');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'heading' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:2000'],
            'signature_name' => ['nullable', 'string', 'max:120'],
            'signature_title' => ['nullable', 'string', 'max:120'],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'locale' => ['required', Rule::in(config('m3een.locales'))],
            'is_default' => ['boolean'],
        ]);
    }

    private function authorizeManage(Request $request): void
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($me !== null && $this->authorizer->allowsEverywhere($me, 'settings.manage'), 403);
    }
}
