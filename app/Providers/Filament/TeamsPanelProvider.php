<?php

namespace App\Providers\Filament;

use App\Filament\Help\HelpResource;
use App\Filament\Member\Clusters\Account;
use App\Filament\Navigation\CrossPanelLinks;
use App\Filament\Navigation\OpenAppMenuItem;
use App\Filament\Navigation\OpenOnMobileLink;
use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Pages\Dashboard;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\MerchandiseBasketLines\Pages\ListMerchandiseBasketLines;
use App\Filament\Tours\ToursPlugin;
use App\Http\Middleware\RedirectPhonesToMobile;
use App\Http\Middleware\RememberTenantTeam;
use App\Http\Middleware\RequireProfileConfirmation;
use App\Http\Middleware\ShowPublicBookingSummary;
use App\Models\Team;
use App\Tours\RegisteredTours;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use RalphJSmit\Filament\Activitylog\FilamentActivitylog;
use Saade\FilamentFullCalendar\FilamentFullCalendarPlugin;

class TeamsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('teams')
            ->path('teams')
            ->emailVerification()
            ->colors([
                'primary' => Color::Sky,
            ])
            ->favicon(asset('icon.svg'))
            ->viteTheme('resources/css/filament/theme.css')
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => (string) resolve(Vite::class)('resources/js/booking-weather.js'),
                scopes: ViewBooking::class,
            )
            ->renderHook(PanelsRenderHook::FOOTER, fn (): string => OpenOnMobileLink::render())
            ->plugin(FilamentActivitylog::make())
            ->plugin(FilamentFullCalendarPlugin::make())
            ->plugin(ToursPlugin::make()->tours(RegisteredTours::all()))
            ->tenant(Team::class, slugAttribute: 'slug')
            ->tenantMiddleware([
                RememberTenantTeam::class,
            ], isPersistent: true)
            ->navigationGroups(NavigationGroup::class)
            ->discoverResources(in: app_path('Filament/Teams/Resources'), for: 'App\\Filament\\Teams\\Resources')
            ->resources([
                HelpResource::class,
            ])
            ->discoverPages(in: app_path('Filament/Teams/Pages'), for: 'App\\Filament\\Teams\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->userMenuItems([
                OpenAppMenuItem::make(),
                Account::userMenuItem(),
                Action::make('help')
                    ->label(__('Help'))
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->url(fn (): string => HelpResource::getUrl())
                    ->alpineClickHandler('$event.preventDefault(); $dispatch(\'tours-open-help\')')
                    ->extraAttributes(TourTarget::attributes('member.user-menu.help'))
                    ->sort(1),
            ])
            ->navigationItems(CrossPanelLinks::forTeamsPanel())
            ->discoverWidgets(in: app_path('Filament/Teams/Widgets'), for: 'App\\Filament\\Teams\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_AFTER,
                fn (): View => view('filament.hooks.shop-basket-trigger'),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): View => view('filament.resources.merchandise-basket-lines.qty-focus'),
                scopes: ListMerchandiseBasketLines::class,
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                ShowPublicBookingSummary::class,
                Authenticate::class,
                RequireProfileConfirmation::class,
                RedirectPhonesToMobile::class,
            ]);
    }
}
