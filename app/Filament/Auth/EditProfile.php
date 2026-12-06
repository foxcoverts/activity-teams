<?php

namespace App\Filament\Auth;

use App\Actions\DeleteUserAction;
use App\Actions\ExportPersonalDataAction;
use App\Filament\Forms\Components\TimezoneSelect;
use App\Filament\Schemas\ContactFields;
use App\Models\User;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EditProfile extends BaseEditProfile
{
    public static function getLabel(): string
    {
        return __('Profile');
    }

    public static function userMenuItem(): Action
    {
        return Action::make('profile')
            ->label(fn (): string => static::getLabel())
            ->icon(Heroicon::UserCircle)
            ->url(fn (): string => static::getUrl(panel: 'member'))
            ->extraAttributes(TourTarget::attributes('member.user-menu.profile'))
            ->sort(-1);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->model($this->getUser())
            ->operation('edit')
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Personal details'))
                    ->icon(Heroicon::User)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        $this->getNameFormComponent(),
                        $this->getEmailFormComponent(),
                        TimezoneSelect::make('timezone')
                            ->searchable(),
                    ]),
                Section::make(__('Contact details'))
                    ->icon(Heroicon::OutlinedPhone)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        ContactFields::phoneNotice(),
                        ContactFields::phoneInput('phone'),
                    ]),
                Section::make(__('Emergency contact'))
                    ->icon(Heroicon::OutlinedHeart)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema(ContactFields::emergencyFields()),
                Section::make(__('Avatar'))
                    ->extraAttributes(TourTarget::attributes('member.edit-profile.avatar'))
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        SchemaView::make('filament.auth.profile-avatar'),
                        Actions::make([
                            Action::make('changeGravatar')
                                ->label(__('Change on Gravatar'))
                                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                                ->outlined()
                                ->color(Palette::neutral())
                                ->url('https://gravatar.com/profile/avatars', shouldOpenInNewTab: true)
                                ->extraAttributes(['rel' => 'noopener noreferrer']),
                        ])->alignment(Alignment::End),
                    ]),
                ContactFields::privacyNoticeLink(),
            ]);
    }

    protected function getEmailFormComponent(): Component
    {
        $user = $this->getUser();
        assert($user instanceof User);
        $hint = ContactFields::emailVerifiedHint($user);

        return parent::getEmailFormComponent()
            ->hintIcon($hint['icon'])
            ->hintColor($hint['color'])
            ->hint($hint['hint']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        assert($record instanceof User);

        $emailChanged = array_key_exists('email', $data) && $data['email'] !== $record->email;

        $record->fill($data);

        if ($emailChanged) {
            $record->email_verified_at = null;
        }

        $record->profile_confirmed_at = now();
        $record->save();

        if ($emailChanged) {
            $record->sendEmailVerificationNotification();
        }

        return $record;
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make($this->getFormActions())
                            ->alignment($this->getFormActionsAlignment())
                            ->key('form-actions'),
                    ]),
                $this->twoFactorSection(),
                Actions::make([
                    $this->downloadDataAction(),
                    $this->deleteAccountAction(),
                ]),
            ]);
    }

    protected function twoFactorSection(): Section
    {
        $user = $this->getUser();
        assert($user instanceof User);

        return Section::make(__('Two-factor authentication'))
            ->icon(Heroicon::OutlinedShieldCheck)
            ->description(fn (): ?string => $this->twoFactorNudge($user))
            ->columns(1)
            ->columnSpanFull()
            ->divided()
            ->schema(collect(Filament::getMultiFactorAuthenticationProviders())
                ->sortBy(fn (MultiFactorAuthenticationProvider $provider): int => $provider->isEnabled($user) ? 0 : 1)
                ->map(fn (MultiFactorAuthenticationProvider $provider): Component => Group::make($provider->getManagementSchemaComponents())
                    ->statePath($provider->getId()))
                ->values()
                ->all());
    }

    protected function twoFactorNudge(User $user): ?string
    {
        if ($user->hasTwoFactor()) {
            return null;
        }

        if ($user->isSystemAdmin() || $user->hasOversight()) {
            return __('You need two-factor authentication to use Admin. Set up an authenticator app, such as 1Password, or email codes.');
        }

        if ($user->managedTeams()->exists()) {
            return __('Recommended for team managers. Set up an authenticator app, such as 1Password, or email codes.');
        }

        return __('Add a second step when you sign in, using an authenticator app, such as 1Password, or email codes.');
    }

    protected function downloadDataAction(): Action
    {
        return Action::make('downloadData')
            ->label(__('Download my data'))
            ->action(function (): StreamedResponse {
                $user = $this->getUser();
                assert($user instanceof User);
                $payload = app(ExportPersonalDataAction::class)->export($user);

                return response()->streamDownload(function () use ($payload): void {
                    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                }, 'personal-data.json', ['Content-Type' => 'application/json']);
            });
    }

    protected function deleteAccountAction(): Action
    {
        return Action::make('deleteAccount')
            ->label(__('Delete account'))
            ->color('danger')
            ->schema([
                TextInput::make('password')
                    ->label(__('Current password'))
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->modalHeading(__('Delete your account'))
            ->modalDescription(__('Your name, qualifications, past attendance history will be kept. Contact details, credentials, tokens, and preferences are removed immediately or after 30 days. You will not be able to sign in after you confirm.'))
            ->modalSubmitActionLabel(__('Delete account'))
            ->visible(function (): bool {
                $user = $this->getUser();

                return $user instanceof User && ! $user->isLastSystemAdmin();
            })
            ->action(function (array $data): void {
                $user = $this->getUser();
                assert($user instanceof User);

                try {
                    app(DeleteUserAction::class)->delete($user, $user, $data['password'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(collect($exception->errors())->flatten()->first() ?: __('This account cannot be deleted.'))
                        ->send();

                    return;
                }

                Filament::auth()->logout();
                Auth::logout();
                session()->invalidate();
                session()->regenerateToken();

                $this->redirect(route('account.deleted'));
            });
    }
}
