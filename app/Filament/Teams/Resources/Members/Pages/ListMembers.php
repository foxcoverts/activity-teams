<?php

namespace App\Filament\Teams\Resources\Members\Pages;

use App\Actions\SendTeamInvitationAction;
use App\Enums\MembershipRole;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;

    /**
     * @return Action[]
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label('Add a member')
                ->visible(fn (): bool => MemberResource::canInvite())
                ->modalHeading(__('Add a member'))
                ->modalIcon(Heroicon::User)
                ->modalDescription(__('They are added to your team straight away and sent an invitation to take over this name with their own account.'))
                ->extraAttributes(TourTarget::attributes('teams.members.add'))
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255)
                        ->extraFieldWrapperAttributes(TourTarget::attributes('teams.members.add-form')),
                    TextInput::make('email')
                        ->label('Email address to invite')
                        ->email()
                        ->required(),
                    ToggleButtons::make('role')
                        ->options(MembershipRole::class)
                        ->default(MembershipRole::Member)
                        ->inline()
                        ->required(),
                    Toggle::make('under_18')
                        ->label(__('Under 18'))
                        ->default(false),
                ])
                ->action(function (array $data, Schema $schema): void {
                    try {
                        resolve(SendTeamInvitationAction::class)->add(
                            auth()->user(),
                            MemberResource::currentTeam(),
                            $data['name'],
                            $data['email'],
                            MembershipRole::from((string) ($data['role']->value ?? $data['role'])),
                            (bool) ($data['under_18'] ?? false),
                        );
                    } catch (ValidationException $validationException) {
                        MemberResource::reportOnField($validationException, $schema, 'email');
                    }

                    Notification::make()->success()->title(__('Member added and invitation sent'))->send();
                }),
        ];
    }
}
