<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Membership;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Messaging\Channels\ChannelRegistry;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A member's own notifications in this academy, and their email choices.
 * Only one's own rows are ever read or changed.
 */
class NotificationController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        $preference = NotificationPreference::query()->where('membership_id', $me->id)->first();

        return Inertia::render('notifications/index', [
            'notifications' => Notification::query()
                ->where('membership_id', $me->id)
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn (Notification $n) => [
                    'id' => $n->id,
                    'type' => $n->type,
                    'data' => $n->data,
                    'url' => $n->url,
                    'read_at' => $n->read_at?->toIso8601String(),
                    'created_at' => $n->created_at->toIso8601String(),
                ]),
            'preferences' => [
                'email_enabled' => $preference->email_enabled ?? true,
                'email_muted_types' => $preference->email_muted_types ?? [],
                'sms' => $preference?->sms_opted_in_at !== null,
                'whatsapp' => $preference?->whatsapp_opted_in_at !== null,
                'phone' => $request->user()->phone,
            ],
            // SMS and WhatsApp are offered only where the academy connected them.
            'channels' => IntegrationAccount::query()->whereIn('provider', array_keys(ChannelRegistry::PROVIDERS))
                ->where('status', 'active')->where('is_enabled', true)->pluck('provider')
                ->map(fn ($p) => ChannelRegistry::PROVIDERS[$p])->unique()->values(),
            'types' => Notification::TYPES,
        ]);
    }

    /** Opens a notification: marks it read and follows its link. */
    public function open(Request $request, Notification $notification): RedirectResponse
    {
        abort_unless($notification->membership_id === $this->me($request)->id, 404);

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification->url !== null && str_starts_with($notification->url, '/') && ! str_starts_with($notification->url, '//')
            ? redirect($notification->url)
            : redirect()->route('notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        Notification::query()
            ->where('membership_id', $this->me($request)->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back();
    }

    public function preferences(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        $data = $request->validate([
            'email_enabled' => ['required', 'boolean'],
            'email_muted_types' => ['array', 'max:20'],
            'email_muted_types.*' => ['string', Rule::in(Notification::TYPES)],
        ]);

        NotificationPreference::query()->updateOrCreate(
            ['membership_id' => $me->id],
            ['email_enabled' => $data['email_enabled'], 'email_muted_types' => array_values(array_unique($data['email_muted_types'] ?? []))],
        );

        return back()->with('status', 'notification-preferences-saved');
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
