<?php

namespace App\Modules\People\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\StudentDevice;
use App\Modules\Learning\Services\DeviceGuard;
use App\Modules\People\Services\StudentDirectory;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The academy's device limit and each student's devices. The limit is an
 * academy setting (settings.manage); freeing a student's device needs the
 * right to manage that student.
 */
class StudentDeviceController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly StudentDirectory $directory,
        private readonly DeviceGuard $devices,
        private readonly AuditLogger $audit,
    ) {}

    public function updateLimit(Request $request): RedirectResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate(['device_limit' => ['nullable', 'integer', 'min:1', 'max:10']]);

        $settings = AcademySettings::current();
        $before = $settings->device_limit;
        $settings->forceFill(['device_limit' => $data['device_limit'] ?? null])->save();
        $this->audit->record('learning.device_limit_changed', $settings, before: ['device_limit' => $before], after: ['device_limit' => $settings->device_limit]);

        return back()->with('status', 'device-limit-saved');
    }

    /** The moving name-and-e-mail watermark over lesson videos. */
    public function updateWatermark(Request $request): RedirectResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate(['video_watermark' => ['required', 'boolean']]);

        $settings = AcademySettings::current();
        $before = (bool) $settings->video_watermark;
        $settings->forceFill(['video_watermark' => (bool) $data['video_watermark']])->save();
        $this->audit->record('learning.video_watermark_changed', $settings, before: ['video_watermark' => $before], after: ['video_watermark' => $settings->video_watermark]);

        return back()->with('status', 'video-watermark-saved');
    }

    public function destroy(Request $request, Membership $student, string $device): RedirectResponse
    {
        $me = $this->context->membershipFor($request->user()->id) ?? abort(403);
        abort_unless($this->directory->canSee($me, $student), 404);
        abort_unless($this->directory->canManage($me, $student), 403);

        $record = StudentDevice::query()->whereKey($device)->where('membership_id', $student->id)->firstOrFail();
        $this->devices->remove($record, $me);

        return back()->with('status', 'device-removed');
    }
}
