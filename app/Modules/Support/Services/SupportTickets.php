<?php

namespace App\Modules\Support\Services;

use App\Models\User;
use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Models\SupportTicketMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Support tickets of the academy in scope. The same code serves the
 * academy (side "academy", on its own host) and M3een staff (side
 * "staff", on admin.m3een.io inside the academy's scope).
 */
class SupportTickets
{
    public function __construct(private readonly Notifier $notifier) {}

    /** @param array{subject: string, category: string, priority: string, body: string} $data */
    public function open(User $user, array $data): SupportTicket
    {
        return DB::transaction(function () use ($user, $data) {
            for ($try = 0; ; $try++) {
                try {
                    $ticket = DB::transaction(fn () => SupportTicket::query()->create([
                        'number' => 'S-'.now()->format('ym').'-'.Str::upper(Str::random(6)),
                        'opened_by' => $user->id,
                        'subject' => $data['subject'],
                        'category' => $data['category'],
                        'priority' => $data['priority'],
                        'status' => SupportTicket::OPEN,
                        'last_message_at' => now(),
                    ]));
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($try >= 3) {
                        throw $e;
                    }
                }
            }

            $this->message($ticket, $user, 'academy', $data['body']);

            return $ticket;
        });
    }

    /**
     * Adds a message. An academy message (re)opens the ticket; a staff reply
     * marks it answered and tells the person who opened it. An internal
     * note changes nothing the academy can see.
     */
    public function reply(SupportTicket $ticket, User $user, string $side, string $body, bool $internal = false): SupportTicketMessage
    {
        return DB::transaction(function () use ($ticket, $user, $side, $body, $internal) {
            $message = $this->message($ticket, $user, $side, $body, $internal);

            if ($internal) {
                return $message;
            }

            $ticket->update([
                'status' => $side === 'staff' ? SupportTicket::ANSWERED : SupportTicket::OPEN,
                'closed_at' => null,
                'last_message_at' => now(),
            ]);

            if ($side === 'staff' && $ticket->opened_by !== null) {
                $membershipId = Membership::query()->where('user_id', $ticket->opened_by)->value('id');
                if ($membershipId !== null) {
                    $this->notifier->send([$membershipId], 'support_reply', ['number' => $ticket->number, 'subject' => $ticket->subject], '/manage/support/'.$ticket->id);
                }
            }

            return $message;
        });
    }

    public function close(SupportTicket $ticket): void
    {
        $ticket->update(['status' => SupportTicket::CLOSED, 'closed_at' => now()]);
    }

    public function reopen(SupportTicket $ticket): void
    {
        $ticket->update(['status' => SupportTicket::OPEN, 'closed_at' => null]);
    }

    private function message(SupportTicket $ticket, User $user, string $side, string $body, bool $internal = false): SupportTicketMessage
    {
        return SupportTicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'author_id' => $user->id,
            'side' => $side,
            'body' => $body,
            'internal' => $internal && $side === 'staff',
        ]);
    }
}
