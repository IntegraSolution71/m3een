<?php

namespace App\Modules\Certificates\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Services\CertificateService;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public certificate page (anyone with the serial can verify it, on
 * the academy's own host only), and issuing or revoking by staff.
 */
class CertificateController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CourseAccess $access,
        private readonly CertificateService $certificates,
    ) {}

    public function show(string $serial): Response
    {
        $certificate = Certificate::query()->where('serial', strtoupper($serial))->firstOrFail();

        return Inertia::render('certificate', [
            'certificate' => $this->certificates->render($certificate, $this->context->require()->name),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['serial' => ['required', 'string', 'max:24']]);

        return redirect()->route('certificates.show', ['serial' => strtoupper(trim($data['serial']))]);
    }

    public function issue(Request $request, Course $course, Enrollment $enrollment): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($enrollment->course_id === $course->id, 404);
        abort_unless($this->access->can($me, 'students.manage', $course), 403);

        $this->certificates->issueManually($enrollment, $me);

        return back()->with('status', 'certificate-issued');
    }

    public function revoke(Request $request, Course $course, Enrollment $enrollment): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($enrollment->course_id === $course->id, 404);
        abort_unless($this->access->can($me, 'students.manage', $course), 403);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        $certificate = Certificate::query()->where('enrollment_id', $enrollment->id)->firstOrFail();
        $this->certificates->revoke($certificate, $data['reason'] ?? null);

        return back()->with('status', 'certificate-revoked');
    }
}
