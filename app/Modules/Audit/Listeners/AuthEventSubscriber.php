<?php

namespace App\Modules\Audit\Listeners;

use App\Modules\Audit\AuditLogger;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\SessionScope;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes sign-in and security events to the audit log, and binds a new web
 * session to the host it was created on.
 */
class AuthEventSubscriber
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DatabaseScope $scope,
        private readonly SessionScope $sessionScope,
    ) {}

    public function onLogin(Login $event): void
    {
        if ($event->guard === 'web' && request()->hasSession()) {
            request()->session()->put(SessionScope::KEY, $this->sessionScope->current());
        }

        $this->scope->bindUser((string) $event->user->getAuthIdentifier());
        $this->audit->record('auth.login', 'users', (string) $event->user->getAuthIdentifier(),
            after: ['guard' => $event->guard, 'remember' => $event->remember],
            actorUserId: (string) $event->user->getAuthIdentifier());
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user !== null) {
            $id = (string) $event->user->getAuthIdentifier();
            $this->audit->record('auth.logout', 'users', $id, actorUserId: $id);
        }
    }

    public function onFailed(Failed $event): void
    {
        // The e-mail tried is kept, never the password.
        $this->audit->record('auth.failed', 'users', $event->user?->getAuthIdentifier() === null ? null : (string) $event->user->getAuthIdentifier(),
            after: ['email' => $event->credentials['email'] ?? null]);
    }

    public function onLockout(Lockout $event): void
    {
        $this->audit->record('auth.lockout', after: ['email' => $event->request->input('email')]);
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        $id = (string) $event->user->getAuthIdentifier();
        $this->audit->record('auth.password_reset', 'users', $id, actorUserId: $id);
    }

    public function onRegistered(Registered $event): void
    {
        $id = (string) $event->user->getAuthIdentifier();
        $this->audit->record('auth.registered', 'users', $id, actorUserId: $id);
    }

    public function onVerified(Verified $event): void
    {
        if (! $event->user instanceof Authenticatable) {
            return;
        }

        $id = (string) $event->user->getAuthIdentifier();
        $this->audit->record('auth.email_verified', 'users', $id, actorUserId: $id);
    }

    public function onTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->audit->record('auth.mfa_enabled', 'users', (string) $event->user->getAuthIdentifier());
    }

    public function onTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->audit->record('auth.mfa_disabled', 'users', (string) $event->user->getAuthIdentifier());
    }

    public function onRecoveryCodes(RecoveryCodesGenerated $event): void
    {
        $this->audit->record('auth.mfa_recovery_codes_generated', 'users', (string) $event->user->getAuthIdentifier());
    }

    public function onTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->audit->record('auth.mfa_failed', 'users', (string) $event->user->getAuthIdentifier());
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Logout::class => 'onLogout',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            PasswordReset::class => 'onPasswordReset',
            Registered::class => 'onRegistered',
            Verified::class => 'onVerified',
            TwoFactorAuthenticationConfirmed::class => 'onTwoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'onTwoFactorDisabled',
            RecoveryCodesGenerated::class => 'onRecoveryCodes',
            TwoFactorAuthenticationFailed::class => 'onTwoFactorFailed',
        ];
    }
}
