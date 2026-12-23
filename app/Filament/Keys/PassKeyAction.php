<?php

namespace App\Filament\Keys;

use App\Actions\PassKeyAction as PassKey;
use App\Filament\Member\Resources\Keys\KeyResource as MemberKeyResource;
use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Support\Person;
use App\Models\Key;
use App\Models\User;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

class PassKeyAction
{
    public static function make(): Action
    {
        return Action::make('pass')
            ->label(__('Pass'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading(__('Pass key'))
            ->modalIcon(Heroicon::OutlinedKey)
            ->authorize(fn (Key $record): bool => auth()->user()?->can('pass', $record) ?? false)
            ->visible(fn (Key $record): bool => self::canShow($record))
            ->extraAttributes(TourTarget::attributes('member.keys.pass'))
            ->schema([
                PersonSelect::make('holder_id')
                    ->label(__('Pass to'))
                    ->options(fn (Key $record): array => $record->passOptions())
                    ->getOptionLabelUsing(function (?string $value): ?string {
                        $person = Person::resolveId($value);

                        return $person instanceof User
                            ? Person::optionLabel($person)
                            : null;
                    })
                    ->visible(fn (Key $record): bool => $record->passRecipients()->isNotEmpty())
                    ->required()
                    ->selectablePlaceholder(false)
                    ->extraFieldWrapperAttributes(TourTarget::attributes('member.keys.pass-holder')),
            ])
            ->modalSubmitAction(fn (Action $action, Key $record): Action|false => $record->passRecipients()->isNotEmpty()
                ? $action
                : false)
            ->extraModalFooterActions(fn (Key $record): array => [
                self::returnToCupboard($record),
            ])
            ->action(function (Key $record, array $data): void {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                (new PassKey)($user, $record, (string) $data['holder_id']);
            })
            ->successRedirectUrl(fn (): ?string => self::successUrl());
    }

    private static function returnToCupboard(Key $record): Action
    {
        return Action::make('returnToCupboard')
            ->label(__('Return to cupboard'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color(Palette::uncertain())
            ->visible($record->holder_id !== null)
            ->requiresConfirmation()
            ->modalHeading(__('Return key to the cupboard?'))
            ->modalDescription((string) $record->holder_id === (string) auth()->id()
                ? __('You will no longer hold it. Only a team manager can give it out again.')
                : __(':name will no longer hold it. Only a team manager can give it out again.', [
                    'name' => $record->holder?->name,
                ]))
            ->modalIcon(Heroicon::OutlinedArchiveBox)
            ->modalSubmitActionLabel(__('Yes, return to cupboard'))
            ->cancelParentActions()
            ->action(function () use ($record): void {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                (new PassKey)($user, $record, null);
            })
            ->successRedirectUrl(fn (): ?string => self::successUrl());
    }

    private static function successUrl(): ?string
    {
        return Filament::getCurrentPanel()?->getId() === 'member'
            ? MemberKeyResource::getUrl('index')
            : null;
    }

    private static function canShow(Key $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->can('pass', $record)
            && $record->hasPassDestination();
    }
}
