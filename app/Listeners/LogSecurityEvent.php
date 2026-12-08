<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes auth and 2FA events to the `security` log channel. Context is the user
 * id (or the attempted email when there is no session user yet) and the IP,
 * never a password, code, secret or token.
 */
class LogSecurityEvent
{
    public function handle(
        Login|Failed|Lockout|Logout|PasswordReset|TwoFactorAuthenticationEnabled|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled|TwoFactorAuthenticationFailed|RecoveryCodesGenerated $event,
    ): void {
        $ip = request()->ip();
        $log = Log::channel('security');

        match (true) {
            $event instanceof Failed => $log->warning('auth.failed', [
                'user_id' => $event->user?->getAuthIdentifier(),
                'email' => $this->email($event->credentials['email'] ?? null),
                'ip' => $ip,
            ]),
            $event instanceof Lockout => $log->warning('auth.lockout', [
                'email' => $this->email($event->request->input('email')),
                'ip' => $ip,
            ]),
            $event instanceof TwoFactorAuthenticationFailed => $log->warning('auth.two_factor_failed', [
                'user_id' => $event->user->getAuthIdentifier(),
                'ip' => $ip,
            ]),
            default => $log->info($this->name($event), [
                'user_id' => $event->user->getAuthIdentifier(),
                'ip' => $ip,
            ]),
        };
    }

    private function name(Login|Logout|PasswordReset|TwoFactorAuthenticationEnabled|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled|RecoveryCodesGenerated $event): string
    {
        return match (true) {
            $event instanceof Login => 'auth.login',
            $event instanceof Logout => 'auth.logout',
            $event instanceof PasswordReset => 'auth.password_reset',
            $event instanceof TwoFactorAuthenticationEnabled => 'auth.two_factor_enabled',
            $event instanceof TwoFactorAuthenticationConfirmed => 'auth.two_factor_confirmed',
            $event instanceof TwoFactorAuthenticationDisabled => 'auth.two_factor_disabled',
            $event instanceof RecoveryCodesGenerated => 'auth.recovery_codes_generated',
        };
    }

    /**
     * Attacker supplied: keep only a bounded string.
     */
    private function email(mixed $email): ?string
    {
        return is_string($email) ? mb_substr($email, 0, 255) : null;
    }
}
