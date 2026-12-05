<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Auth\Register;
use App\Filament\Help\HelpResource;
use App\Filament\Member\NavigationGroup;
use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Pages\Feeds;
use App\Filament\Member\Pages\NotificationSettings;
use App\Filament\Navigation\CrossPanelLinks;
use App\Filament\Pages\ChangePassword;
use App\Filament\Tours\ToursPlugin;
use App\Http\Middleware\RequireProfileConfirmation;
use App\Http\Middleware\ShowPublicBookingSummary;
use App\Tours\Member\AvatarTour;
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
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use RalphJSmit\Filament\Activitylog\FilamentActivitylog;
use Saade\FilamentFullCalendar\FilamentFullCalendarPlugin;

class MemberPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('member')
            ->path('')
            ->homeUrl(fn (): string => Dashboard::getUrl())
            ->login(Login::class)
            ->registration(Register::class)
            ->passwordReset()
            ->emailVerification()
            ->profile(EditProfile::class, isSimple: false)
            ->colors([
                'primary' => Color::Sky,
            ])
            ->favicon(asset('icon.svg'))
            ->viteTheme('resources/css/filament/theme.css')
            ->plugin(FilamentActivitylog::make())
            ->plugin(FilamentFullCalendarPlugin::make())
            ->plugin(ToursPlugin::make()->tours([
                ActivitiesTour::class,
                AvatarTour::class,
                BookingViewTour::class,
                CalendarFeedsTour::class,
                CompleteDebriefTour::class,
                CreateBookingTour::class,
                DashboardTour::class,
                EquipmentSetsTour::class,
                InboxTour::class,
                InviteBookingPeopleTour::class,
                InviteTeamMembersTour::class,
                LeadInstructorTour::class,
                ManageBookingAttendanceTour::class,
                MaybeBookingTour::class,
                OrganiseEquipmentSetsTour::class,
                PassKeyTour::class,
                RespondToBookingTour::class,
                RespondToTaskTour::class,
                VenuesTour::class,
            ]))
            ->navigationGroups(NavigationGroup::class)
            ->discoverResources(in: app_path('Filament/Member/Resources'), for: 'App\\Filament\\Member\\Resources')
            ->resources([
                HelpResource::class,
            ])
            ->discoverPages(in: app_path('Filament/Member/Pages'), for: 'App\\Filament\\Member\\Pages')
            ->pages([
                Dashboard::class,
                ChangePassword::class,
            ])
            ->userMenuItems([
                EditProfile::userMenuItem(),
                Action::make('help')
                    ->label(__('Help'))
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->url(fn (): string => HelpResource::getUrl())
                    ->alpineClickHandler('$event.preventDefault(); $dispatch(\'tours-open-help\')')
                    ->extraAttributes(TourTarget::attributes('member.user-menu.help'))
                    // Keep sort >= 0. A negative sort places Help before the theme switcher;
                    // Filament then treats Profile as a non-link header when the first
                    // before-theme item has no URL (user-menu.blade.php $hasProfileHeader).
                    ->sort(0),
                NotificationSettings::userMenuItem(),
                Feeds::userMenuItem(),
                ChangePassword::userMenuItem(),
            ])
            ->navigationItems(CrossPanelLinks::forMemberPanel())
            ->discoverWidgets(in: app_path('Filament/Member/Widgets'), for: 'App\\Filament\\Member\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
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
