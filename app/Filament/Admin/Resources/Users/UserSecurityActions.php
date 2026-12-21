<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users;

use App\Actions\AccountRecoveryAction;
use App\Models\User;
use App\Support\Palette;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class UserSecurityActions
{
    public static function group(?User $record = null): ActionGroup
    {
        return ActionGroup::make([
            static::sendPasswordReset($record),
            static::resetTwoFactor($record),
        ])
            ->record($record)
            ->label(__('Security'))
            ->icon(Heroicon::OutlinedShieldCheck)
            ->button()
            ->color(Palette::neutral())
            ->visible(fn (User $record): bool => static::canManage($record));
    }

    public static function sendPasswordReset(?User $record = null): Action
    {
        return Action::make('sendPasswordReset')
            ->record($record)
            ->label(__('Send password reset link'))
            ->icon(Heroicon::OutlinedKey)
            ->modalIcon(Heroicon::OutlinedKey)
            ->modalHeading(__('Send password reset link'))
            ->modalDescription(__('We will email a link to this person so they can choose a new password. Their current password keeps working until they do.'))
            ->modalSubmitActionLabel(__('Send link'))
            ->visible(fn (User $record): bool => static::canManage($record) && filled($record->email) && filled($record->password))
            ->action(function (User $record): void {
                $actor = auth()->user();
                $sent = resolve(AccountRecoveryAction::class)->sendPasswordResetLink($record, $actor instanceof User ? $actor : null);

                if (! $sent) {
                    Notification::make()
                        ->danger()
                        ->title(__('The reset link could not be sent. Try again in a minute.'))
                        ->send();

                    return;
                }

                Notification::make()->success()->title(__('Password reset link sent'))->send();
            });
    }

    public static function resetTwoFactor(?User $record = null): Action
    {
        return Action::make('resetTwoFactor')
            ->record($record)
            ->label(__('Reset two-factor'))
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color(Palette::destructive())
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedShieldExclamation)
            ->modalHeading(__('Reset two-factor authentication'))
            ->modalDescription(__('This turns off their authenticator app, recovery codes, and email codes. They can sign in with their password alone and set two-factor up again. We will email them to say it was reset.'))
            ->modalSubmitActionLabel(__('Reset two-factor'))
            ->visible(fn (User $record): bool => static::canManage($record) && $record->hasTwoFactor())
            ->action(function (User $record): void {
                $actor = auth()->user();
                resolve(AccountRecoveryAction::class)->resetTwoFactor($record, $actor instanceof User ? $actor : null);

                Notification::make()->success()->title(__('Two-factor authentication reset'))->send();
            });
    }

    protected static function canManage(User $record): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && $actor->isSystemAdmin() && ! $record->trashed();
    }
}
