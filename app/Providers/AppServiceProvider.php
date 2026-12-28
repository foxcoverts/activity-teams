<?php

namespace App\Providers;

use App\Filament\Member\Resources\Inbox\Actions\MarkAllReadAction;
use App\Filament\Member\Resources\Inbox\Pages\ListNotifications;
use App\Filament\Tours\TourHost;
use App\Http\Responses\FilamentLoginResponse;
use App\Http\Responses\FilamentRegistrationResponse;
use App\Models\User;
use App\Notifications\Channels\InboxDatabaseChannel;
use App\Notifications\PasswordResetLinkNotification;
use App\Notifications\VerifyEmailAddressNotification;
use App\Qualifications\CatalogueCompiler;
use App\Qualifications\QualificationCatalogue;
use App\Support\PasswordPolicy;
use App\Tours\TourRegistry;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse as RegistrationResponseContract;
use Filament\Auth\Notifications\ResetPassword as FilamentResetPassword;
use Filament\Auth\Notifications\VerifyEmail as FilamentVerifyEmail;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsIconAlias;
use Filament\View\PanelsRenderHook;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

/**
 * @property Application $app
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CatalogueCompiler::class);
        $this->app->singleton(QualificationCatalogue::class);
        $this->app->singleton(TourRegistry::class);

        $this->app->bind(LoginResponseContract::class, FilamentLoginResponse::class);
        $this->app->bind(RegistrationResponseContract::class, FilamentRegistrationResponse::class);
        $this->app->bind(FilamentResetPassword::class, PasswordResetLinkNotification::class);
        $this->app->bind(FilamentVerifyEmail::class, VerifyEmailAddressNotification::class);
    }

    public function boot(): void
    {
        Livewire::component('filament.tours.tour-host', TourHost::class);

        $this->app->make(ChannelManager::class)->extend('inbox-database', fn (): InboxDatabaseChannel => new InboxDatabaseChannel);

        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(fn (): Password => PasswordPolicy::rule($this->app->environment()));

        $this->optimizes(
            optimize: 'qualifications:cache',
            clear: 'qualifications:clear',
            key: 'qualifications',
        );

        FilamentIcon::register([
            PanelsIconAlias::USER_MENU_LOGOUT_BUTTON => Heroicon::OutlinedArrowRightStartOnRectangle,
            PanelsIconAlias::WIDGETS_ACCOUNT_LOGOUT_BUTTON => Heroicon::OutlinedArrowRightStartOnRectangle,
        ]);

        FilamentView::registerRenderHook(
            TablesRenderHook::CONTENT_BEFORE,
            function (array $data): View|HtmlString {
                $records = $data['records'] ?? null;

                if ($records === null || count($records) === 0) {
                    return new HtmlString('');
                }

                $livewire = Livewire::current();

                return view('filament.hooks.inbox-selection-idle', [
                    'showMarkAllRead' => MarkAllReadAction::shouldShow($livewire instanceof ListNotifications ? $livewire : null),
                ]);
            },
            scopes: ListNotifications::class,
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::TOPBAR_AFTER,
            fn (): View => view('filament.hooks.profile-confirmation-banner'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::GLOBAL_SEARCH_AFTER,
            fn (): View => view('filament.hooks.inbox-trigger'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::SCRIPTS_AFTER,
            fn (): View => view('filament.hooks.dismiss-tooltips-on-modal-open'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): View => view('partials.browser-icons'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            function (): View|HtmlString {
                $user = auth()->user();

                if (! $user instanceof User) {
                    return new HtmlString('');
                }

                $user->ensureFeedToken();
                $user = $user->fresh();

                if (! $user instanceof User) {
                    return new HtmlString('');
                }

                return view('filament.hooks.feed-links', [
                    'atomUrl' => route('news.atom', $user),
                    'rssUrl' => route('news.rss', $user),
                    'bookingsUrl' => route('booking.ics', $user),
                    'rotaUrl' => route('booking.rota.ics', $user),
                    'tasksUrl' => route('task.ics', $user),
                    'everythingUrl' => route('calendar.everything.ics', $user),
                ]);
            },
        );

        if ($this->app->isLocal()) {
            Event::listen(CommandFinished::class, function (CommandFinished $event): void {
                if ($event->command === 'ide-helper:models' && $event->exitCode === 0) {
                    Process::run([base_path('vendor/bin/pint'), base_path('app/Models')]);
                }
            });
        }
    }
}
