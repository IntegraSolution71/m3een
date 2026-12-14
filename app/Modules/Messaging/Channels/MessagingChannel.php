<?php

namespace App\Modules\Messaging\Channels;

use App\Modules\Live\Models\IntegrationAccount;
use Illuminate\Http\Request;

/**
 * A provider of SMS or WhatsApp messages on an academy's own account.
 * A later M3een-provided account (credits) is another implementation.
 */
interface MessagingChannel
{
    /** sms or whatsapp */
    public function channel(): string;

    /** Checks the credentials; returns a label for the account (sender name or number). */
    public function verify(IntegrationAccount $account): string;

    /** Sends; returns the provider's message id. */
    public function send(IntegrationAccount $account, OutgoingMessage $message): string;

    /** Whether a status webhook is really from the provider for this account. */
    public function validWebhook(IntegrationAccount $account, Request $request): bool;

    /**
     * Status updates in a webhook: provider message id => [status, error].
     *
     * @return array<string, array{0: string, 1: string|null}>
     */
    public function statuses(Request $request): array;
}
