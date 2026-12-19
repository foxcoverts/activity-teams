<?php

namespace App\Filament\Auth;

use App\Filament\Forms\Components\TimezoneSelect;
use App\Filament\Member\Clusters\Account;
use App\Filament\Schemas\ContactFields;
use App\Models\User;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

class EditProfile extends BaseEditProfile
{
    protected static ?string $cluster = Account::class;

    protected string $view = 'filament-panels::pages.page';

    protected static ?string $slug = 'details';

    protected static ?int $navigationSort = 1;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

    public static function getLabel(): string
    {
        return __('Details');
    }

    public static function isSimple(): bool
    {
        return false;
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return (string) str(static::getSlug($panel))->replace('/', '.');
    }

    public static function getRouteName(?Panel $panel = null): string
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();

        return $panel->generateRouteName(static::prependClusterRouteBaseName($panel, static::getRelativeRouteName($panel)));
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
            ]);
    }

    protected function getEmailFormComponent(): Component
    {
        $user = $this->getUser();
        assert($user instanceof User);
        $hint = ContactFields::emailVerifiedHint($user);

        /** @var Field $emailFormComponent */
        $emailFormComponent = parent::getEmailFormComponent();

        return $emailFormComponent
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

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('Details');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Details');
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
            ]);
    }
}
