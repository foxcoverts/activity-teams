<?php

namespace App\Filament\Member\Pages;

use App\Actions\DeleteUserAction;
use App\Actions\ExportPersonalDataAction;
use App\Filament\Member\Clusters\Account;
use App\Filament\Schemas\ContactFields;
use App\Models\User;
use App\Support\Palette;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class YourData extends Page
{
    protected static ?string $cluster = Account::class;

    protected static ?string $slug = 'data';

    protected static ?int $navigationSort = 5;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected string $view = 'filament-panels::pages.page';

    public static function getNavigationLabel(): string
    {
        return __('Your data');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Your data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Your data'))
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->columns(1)
                    ->columnSpanFull()
                    ->divided()
                    ->schema([
                        Actions::make([$this->privacyNoticeAction()])
                            ->label(__('Privacy notice'))
                            ->belowContent(__('Read how we use your details, what we keep, and who can see it.')),
                        Actions::make([$this->downloadDataAction()])
                            ->label(__('Download my data'))
                            ->belowContent(__('Get a JSON file with the personal details we hold about you.')),
                        Actions::make([$this->deleteAccountAction()])
                            ->label(__('Delete account'))
                            ->belowContent(__('Remove your account and sign out. Your name and attendance history are kept.'))
                            ->visible(fn (): bool => $this->canDeleteAccount()),
                    ]),
            ]);
    }

    protected function privacyNoticeAction(): Action
    {
        return Action::make('privacyNotice')
            ->label(__('View notice'))
            ->link()
            ->url(ContactFields::privacyNoticeUrl())
            ->openUrlInNewTab();
    }

    protected function canDeleteAccount(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ! $user->isLastSystemAdmin();
    }

    protected function downloadDataAction(): Action
    {
        return Action::make('downloadData')
            ->label(__('Download'))
            ->action(function (): StreamedResponse {
                $user = Filament::auth()->user();
                assert($user instanceof User);
                $payload = resolve(ExportPersonalDataAction::class)->export($user);

                return response()->streamDownload(function () use ($payload): void {
                    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                }, 'personal-data.json', ['Content-Type' => 'application/json']);
            });
    }

    protected function deleteAccountAction(): Action
    {
        return Action::make('deleteAccount')
            ->label(__('Delete'))
            ->color(Palette::destructive())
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
            ->visible(fn (): bool => $this->canDeleteAccount())
            ->action(function (array $data): void {
                $user = Filament::auth()->user();
                assert($user instanceof User);

                try {
                    resolve(DeleteUserAction::class)->delete($user, $user, $data['password'] ?? null);
                } catch (ValidationException $validationException) {
                    Notification::make()
                        ->danger()
                        ->title(collect($validationException->errors())->flatten()->first() ?: __('This account cannot be deleted.'))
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
