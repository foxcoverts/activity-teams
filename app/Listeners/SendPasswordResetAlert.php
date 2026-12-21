<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Notifications\AccountSecurityChangedNotification;
use Illuminate\Auth\Events\PasswordReset;

class SendPasswordResetAlert
{
    public function handle(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $event->user->notify(new AccountSecurityChangedNotification(AccountSecurityChangedNotification::PASSWORD));
        }
    }
}
