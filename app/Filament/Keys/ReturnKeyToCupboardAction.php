<?php

namespace App\Filament\Keys;

use App\Actions\PassKeyAction as PassKey;
use App\Filament\Member\Resources\Keys\KeyResource as MemberKeyResource;
use App\Models\Key;
use App\Models\User;
use App\Support\Palette;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

class ReturnKeyToCupboardAction
{
    public static function make(): Action
    {
        return Action::make('returnToCupboard')
            ->label(__('Return to cupboard'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color(Palette::uncertain())
            ->requiresConfirmation()
            ->modalHeading(__('Return key to the cupboard?'))
            ->modalDescription(fn (Key $record): string => (string) $record->holder_id === (string) auth()->id()
                ? __('You will no longer hold it. Only a team manager can give it out again.')
                : __(':name will no longer hold it. Only a team manager can give it out again.', [
                    'name' => $record->holder?->name,
                ]))
            ->modalIcon(Heroicon::OutlinedArchiveBox)
            ->modalSubmitActionLabel(__('Yes, return to cupboard'))
            ->authorize(fn (Key $record): bool => auth()->user()?->can('pass', $record) ?? false)
            ->visible(fn (Key $record): bool => $record->holder_id !== null
                && (auth()->user()?->can('pass', $record) ?? false))
            ->action(function (Key $record): void {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                (new PassKey)($user, $record, null);
            })
            ->successRedirectUrl(fn (): ?string => Filament::getCurrentPanel()?->getId() === 'member'
                ? MemberKeyResource::getUrl('index')
                : null);
    }
}
