<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Member\Pages\Feeds;
use App\Filament\Member\Pages\NotificationSettings;
use App\Filament\Navigation\CrossPanelLinks;
use App\Filament\Pages\ChangePassword;
use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Pages\Dashboard;
use App\Filament\Teams\Resources\MerchandiseBasketLines\Pages\ListMerchandiseBasketLines;
use App\Filament\Tours\ToursPlugin;
use App\Http\Middleware\RememberTenantTeam;
use App\Http\Middleware\RequireProfileConfirmation;
use App\Http\Middleware\ShowPublicBookingSummary;
use App\Models\Team;
use App\Tours\Member\BookingViewTour;
use App\Tours\Member\CalendarFeedsTour;
use App\Tours\Member\CompleteDebriefTour;
use App\Tours\Member\DashboardTour;
use App\Tours\Member\InboxTour;
use App\Tours\Member\LeadInstructorTour;
use App\Tours\Member\MaybeBookingTour;
use App\Tours\Member\PassKeyTour;
use App\Tours\Member\RespondToBookingTour;
use App\Tours\Member\RespondToTaskTour;
use App\Tours\Teams\ActivitiesTour;
use App\Tours\Teams\CreateBookingTour;
use App\Tours\Teams\EquipmentSetsTour;
use App\Tours\Teams\InviteBookingPeopleTour;
use App\Tours\Teams\InviteTeamMembersTour;
use App\Tours\Teams\ManageBookingAttendanceTour;
use App\Tours\Teams\OrganiseEquipmentSetsTour;
use App\Tours\Teams\VenuesTour;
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
            ->login(Login::class)
            ->passwordReset()
            ->emailVerification()
            ->colors([
                'primary' => Color::Sky,
            ])
            ->favicon(asset('icon.svg'))
            ->viteTheme('resources/css/filament/theme.css')
            ->plugin(FilamentActivitylog::make())
            ->plugin(FilamentFullCalendarPlugin::make())
            ->plugin(ToursPlugin::make()->tours([
                DashboardTour::class,
                RespondToBookingTour::class,
                MaybeBookingTour::class,
                RespondToTaskTour::class,
                CompleteDebriefTour::class,
                LeadInstructorTour::class,
                InboxTour::class,
                BookingViewTour::class,
                CreateBookingTour::class,
                InviteBookingPeopleTour::class,
                ManageBookingAttendanceTour::class,
                PassKeyTour::class,
                InviteTeamMembersTour::class,
                ActivitiesTour::class,
                EquipmentSetsTour::class,
                OrganiseEquipmentSetsTour::class,
                VenuesTour::class,
                CalendarFeedsTour::class,
            ]))
            ->tenant(Team::class, slugAttribute: 'slug')
            ->tenantMiddleware([
                RememberTenantTeam::class,
            ], isPersistent: true)
            ->navigationGroups(NavigationGroup::class)
            ->discoverResources(in: app_path('Filament/Teams/Resources'), for: 'App\\Filament\\Teams\\Resources')
            ->discoverPages(in: app_path('Filament/Teams/Pages'), for: 'App\\Filament\\Teams\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->userMenuItems([
                EditProfile::userMenuItem(),
                Action::make('help')
                    ->label(__('Help'))
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->alpineClickHandler('$dispatch(\'tours-open-help\')')
                    ->extraAttributes(TourTarget::attributes('member.user-menu.help'))
                    ->sort(0),
                NotificationSettings::userMenuItem(),
                Feeds::userMenuItem(),
                ChangePassword::userMenuItem(),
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
            ]);
    }
}
