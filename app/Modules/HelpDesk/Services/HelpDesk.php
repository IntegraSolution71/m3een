<?php

namespace App\Modules\HelpDesk\Services;

use App\Modules\HelpDesk\Mail\HelpRequestMail;
use App\Modules\HelpDesk\Models\HelpRequest;
use App\Modules\HelpDesk\Models\HelpRequestMessage;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The academy's help desk: requests from the contact form, replies from
 * either side and the staff's own handling (notes, assignee, status).
 *
 * Staff are the academy's people allowed students.manage everywhere
 * (owner, academy admin, support staff by default). The person who wrote
 * is told of staff replies by e-mail with their private link; a signed-in
 * member also gets an in-app notification.
 */
class HelpDesk
{
    public const string PERMISSION = 'students.manage';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Notifier $notifier,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  array{name: string, email: string, phone: string|null, category: string, subject: string, body: string}  $data
     * @return array{0: HelpRequest, 1: string} the request and its private token
     */
    public function open(array $data, ?Membership $member): array
    {
        $token = Str::random(40);

        $request = DB::transaction(function () use ($data, $member, $token) {
            $request = HelpRequest::query()->create([
                'reference' => $this->newReference(),
                'membership_id' => $member?->id,
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'],
                'category' => $data['category'],
                'subject' => $data['subject'],
                'status' => HelpRequest::OPEN,
                'token_hashes' => hash('sha256', $token),
                'last_message_at' => now(),
            ]);
            HelpRequestMessage::query()->create([
                'help_request_id' => $request->id,
                'author_membership_id' => $member?->id,
                'body' => $data['body'],
            ]);

            return $request;
        });

        $this->notifier->send(
            array_values(array_diff($this->staffIds(), [$member?->id])),
            'help_request',
            ['name' => $request->name, 'subject' => $request->subject, 'reference' => $request->reference],
            '/manage/help-desk/'.$request->id,
        );

        Mail::to($request->email)->queue(new HelpRequestMail('received', $request->reference, $request->subject, $data['body'], $this->linkFor($request, $token)));

        return [$request, $token];
    }

    /** The person who wrote replies (from their link or their account). */
    public function requesterReply(HelpRequest $request, string $body): void
    {
        DB::transaction(function () use ($request, $body) {
            HelpRequestMessage::query()->create([
                'help_request_id' => $request->id,
                'author_membership_id' => $request->membership_id,
                'body' => $body,
            ]);
            $request->update(['status' => HelpRequest::OPEN, 'closed_at' => null, 'last_message_at' => now()]);
        });

        $to = $request->assigned_to !== null ? [$request->assigned_to] : $this->staffIds();
        $this->notifier->send(
            array_values(array_diff($to, [$request->membership_id])),
            'help_request',
            ['name' => $request->name, 'subject' => $request->subject, 'reference' => $request->reference],
            '/manage/help-desk/'.$request->id,
        );
    }

    /** A staff reply (sent to the person) or an internal note (not sent). */
    public function staffReply(HelpRequest $request, Membership $staff, string $body, bool $internal): void
    {
        DB::transaction(function () use ($request, $staff, $body, $internal) {
            HelpRequestMessage::query()->create([
                'help_request_id' => $request->id,
                'author_membership_id' => $staff->id,
                'by_staff' => true,
                'internal' => $internal,
                'body' => $body,
            ]);
            if (! $internal) {
                $request->update(['status' => HelpRequest::ANSWERED, 'closed_at' => null, 'last_message_at' => now()]);
            }
            if ($request->assigned_to === null) {
                $request->update(['assigned_to' => $staff->id]);
            }
        });

        if ($internal) {
            return;
        }

        // A new private link each time: only the hash is kept, so the old
        // one cannot be read back, and both keep working.
        $token = Str::random(40);
        $this->rememberExtraToken($request, $token);

        Mail::to($request->email)->queue(new HelpRequestMail('reply', $request->reference, $request->subject, $body, $this->linkFor($request, $token)));

        if ($request->membership_id !== null) {
            $this->notifier->send([$request->membership_id], 'help_reply', [
                'subject' => $request->subject,
                'reference' => $request->reference,
            ], '/help/'.$request->id, email: false);
        }
    }

    public function isStaff(?Membership $membership): bool
    {
        return $this->authorizer->allowsEverywhere($membership, self::PERMISSION);
    }

    /** @return list<string> */
    public function staffIds(): array
    {
        $candidates = DB::table('membership_roles as mr')
            ->join('role_permissions as rp', fn ($j) => $j->on('rp.role_id', '=', 'mr.role_id')->on('rp.tenant_id', '=', 'mr.tenant_id'))
            ->join('memberships as m', fn ($j) => $j->on('m.id', '=', 'mr.membership_id')->on('m.tenant_id', '=', 'mr.tenant_id'))
            ->where('rp.permission_key', self::PERMISSION)
            ->where('m.status', Membership::STATUS_ACTIVE)
            ->distinct()
            ->pluck('mr.membership_id')
            ->all();

        return array_values(Membership::query()->whereIn('id', $candidates)->get()
            ->filter(fn (Membership $m) => $this->isStaff($m))
            ->map(fn (Membership $m): string => $m->id)
            ->all());
    }

    public function linkFor(HelpRequest $request, string $token): string
    {
        return $this->context->require()->url('/help/'.$request->id.'/'.$token);
    }

    /**
     * Each e-mailed link has its own token. They are kept as hashes in
     * token_hashes, space separated, newest last (at most five).
     */
    private function rememberExtraToken(HelpRequest $request, string $token): void
    {
        $hashes = array_slice([...explode(' ', $request->token_hashes), hash('sha256', $token)], -5);
        $request->forceFill(['token_hashes' => implode(' ', $hashes)])->save();
    }

    private function newReference(): string
    {
        do {
            $reference = 'H-'.strtoupper(Str::random(6));
        } while (HelpRequest::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
