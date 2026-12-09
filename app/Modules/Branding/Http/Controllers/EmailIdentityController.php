<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branding\Mail\TestEmail;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Services\EmailIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Email identity: the sender name and reply-to address of academy mail
 * (domains.view to see, domains.manage to change).
 */
class EmailIdentityController extends Controller
{
    public function edit(EmailIdentity $identity): Response
    {
        // Managing implies seeing; the roles matrix grants one or the other.
        abort_unless(Gate::any(['domains.view', 'domains.manage']), 403);

        $settings = AcademySettings::current();

        return Inertia::render('manage/email', [
            'settings' => $settings->only(['email_from_name', 'email_reply_to']),
            'preview' => [
                'from' => sprintf('%s <%s>', $identity->from()->name, $identity->from()->address),
                'replyTo' => $identity->replyTo()?->address,
            ],
            'canManage' => Gate::allows('domains.manage'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('domains.manage');

        $data = $request->validate([
            // No line breaks or angle brackets: the name goes into a mail header.
            'email_from_name' => ['nullable', 'string', 'max:120', 'not_regex:/[\r\n<>"]/'],
            'email_reply_to' => ['nullable', 'email:rfc', 'max:255'],
        ]);

        AcademySettings::current()->fill($data)->save();

        return back()->with('status', 'email-saved');
    }

    public function test(Request $request): RedirectResponse
    {
        $this->authorize('domains.manage');

        Mail::to($request->user())->send(new TestEmail);

        return back()->with('status', 'email-test-sent');
    }
}
