<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\AccountRecoveryAction;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('users:reset-two-factor {email : Email address of the account to reset}')]
#[Description('Turn off two-factor authentication for an account, for example when the only system admin is locked out')]
class ResetTwoFactorCommand extends Command
{
    public function handle(AccountRecoveryAction $recovery): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user instanceof User) {
            $this->error(__('No account uses that email address.'));

            return self::FAILURE;
        }

        if (! $user->hasTwoFactor()) {
            $this->info(__('That account does not have two-factor authentication turned on.'));

            return self::SUCCESS;
        }

        $recovery->resetTwoFactor($user);

        $this->info(__('Two-factor authentication reset for :email.', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
