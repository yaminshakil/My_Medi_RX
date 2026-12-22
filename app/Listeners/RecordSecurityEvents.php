<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Admin\AuditTrail;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Support\Str;

/** Sign-ins, failed attempts and other account events, for the central log. */
class RecordSecurityEvents
{
    public function handleLogin(Login $event): void
    {
        $this->record('Signed in', $event->user, ['through' => $event->guard === 'api' ? 'app' : 'website']);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user !== null) {
            $this->record('Signed out', $event->user);
        }
    }

    public function handleFailed(Failed $event): void
    {
        $typed = (string) ($event->credentials['email'] ?? '');

        $this->record(
            'Failed sign-in',
            $event->user,
            // Never the whole text: people sometimes type a password in this box.
            $event->user === null && $typed !== '' ? ['typed' => Str::mask($typed, '*', 2)] : [],
            'warning',
        );
    }

    public function handleLockout(Lockout $event): void
    {
        AuditTrail::record('security', 'Sign-in blocked', 'Too many failed sign-ins from one place; sign-in is paused there.', level: 'warning');
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->record('Password reset', $event->user);
    }

    public function handleRegistered(Registered $event): void
    {
        $this->record('Account created', $event->user);
    }

    public function handleScheduledTaskFailed(ScheduledTaskFailed $event): void
    {
        AuditTrail::record('server', 'Scheduled task failed', (string) ($event->task->description ?: Str::afterLast((string) $event->task->command, 'artisan')), level: 'error');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(string $action, mixed $user, array $details = [], string $level = 'info'): void
    {
        $user = $user instanceof User ? $user : null;

        AuditTrail::record('security', $action, $user ? "{$action}: {$user->name}" : "{$action}: unknown account", $user, $user, $details, $level);
    }
}
