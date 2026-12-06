<?php

namespace App\Filament\Member\Pages;

use App\Filament\Member\Clusters\Account;
use App\Models\User;
use App\Notifications\AccountSecurityChangedNotification;
use App\Support\PasswordPolicy;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rules\Password;

/**
 * @property-read Schema $form
 */
class Security extends Page
{
    protected static ?string $cluster = Account::class;

    protected static ?string $slug = 'security';

    protected static ?int $navigationSort = 4;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected string $view = 'filament-panels::pages.page';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Security');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Security');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Password'))
                    ->icon(Heroicon::OutlinedKey)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('currentPassword')
                            ->label(__('Current password'))
                            ->password()
                            ->revealable(filament()->arePasswordsRevealable())
                            ->currentPassword(guard: Filament::getAuthGuard())
                            ->required()
                            ->dehydrated(false),
                        TextInput::make('password')
                            ->label(__('New password'))
                            ->password()
                            ->revealable(filament()->arePasswordsRevealable())
                            ->rule(Password::default())
                            ->helperText(PasswordPolicy::helperText(app()->environment()))
                            ->required()
                            ->same('passwordConfirmation'),
                        TextInput::make('passwordConfirmation')
                            ->label(__('Confirm new password'))
                            ->password()
                            ->revealable(filament()->arePasswordsRevealable())
                            ->required()
                            ->dehydrated(false),
                    ])
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label(__('Change password'))
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save'),
                $this->twoFactorSection(),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = Filament::auth()->user();

        assert($user instanceof User);

        $user->forceFill([
            'password' => $data['password'],
        ])->save();

        $user->notify(new AccountSecurityChangedNotification(AccountSecurityChangedNotification::PASSWORD));

        if (request()->hasSession()) {
            request()->session()->put([
                'password_hash_'.Filament::getAuthGuard() => $user->getAuthPassword(),
            ]);
        }

        $this->form->fill();

        Notification::make()
            ->success()
            ->title(__('Password changed'))
            ->send();
    }

    protected function twoFactorSection(): Section
    {
        $user = Filament::auth()->user();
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
}
