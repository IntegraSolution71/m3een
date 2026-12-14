<?php

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Messaging\Services\PhoneNumbers;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A member's own SMS and WhatsApp choice in this academy: off until they
 * turn it on (opt-in, with the time recorded). The mobile number is kept
 * on their M3een account.
 */
class MessagingPreferenceController extends Controller
{
    public function __invoke(Request $request, TenantContext $context): RedirectResponse
    {
        $me = $context->membershipFor($request->user()->id) ?? abort(403);
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:32'],
            'sms' => ['required', 'boolean'],
            'whatsapp' => ['required', 'boolean'],
        ]);

        $phone = PhoneNumbers::normalize($data['phone'] ?? null);
        if (($data['phone'] ?? null) !== null && $data['phone'] !== '' && $phone === null) {
            throw ValidationException::withMessages(['phone' => __('Enter a mobile number with its country code, such as +201001234567.')]);
        }
        if (($data['sms'] || $data['whatsapp']) && $phone === null) {
            throw ValidationException::withMessages(['phone' => __('A mobile number is needed for SMS or WhatsApp.')]);
        }

        $user = $request->user();
        if ($phone !== $user->phone) {
            $user->forceFill(['phone' => $phone])->save();
        }

        $preference = NotificationPreference::query()->firstOrNew(['membership_id' => $me->id]);
        $preference->fill([
            'sms_opted_in_at' => $data['sms'] ? ($preference->sms_opted_in_at ?? now()) : null,
            'whatsapp_opted_in_at' => $data['whatsapp'] ? ($preference->whatsapp_opted_in_at ?? now()) : null,
        ])->save();

        return back()->with('status', 'messaging-preferences-saved');
    }
}
