<?php

namespace App\Tours\Member;

use App\Filament\Member\Pages\Dashboard;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class DashboardTour implements Tour
{
    public const KEY = 'member.dashboard';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 10;
    }

    public function label(): string
    {
        return __('Your home');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'dashboard',
            'overview',
            'home',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            Dashboard::class,
        ];
    }

    public function autoStart(): bool
    {
        return true;
    }

    public function isOffered(User $user): bool
    {
        return true;
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        return true;
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * @return list<TourStep>
     */
    public function steps(): array
    {
        return [
            TourStep::make(
                null,
                __('Welcome'),
                __('This is your :home. It brings together things you need to act on, what is coming up soon, and what has happened recently.', [
                    'home' => '<span style="display:inline-flex;align-items:center;gap:0.35rem;font-weight:600">'.svg('heroicon-o-home', 'size-4')->toHtml().__('Home').'</span>',
                ]),
            ),
            TourStep::make(
                '.fi-user-menu-trigger',
                __('Your account'),
                __('Open your account menu to reach :profile, settings, and :help. Tap your avatar to open it.', [
                    'profile' => '<strong>'.__('Profile').'</strong>',
                    'help' => '<strong>'.__('Help').'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'member.user-menu.profile',
                __('Profile'),
                __('Update your personal details, contact details, and emergency contact details in :profile.', [
                    'profile' => '<strong>'.__('Profile').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::UserMenuOpen),
            TourStep::make(
                'member.user-menu.notifications',
                __('Notifications'),
                __('Choose what you are emailed about in :notifications.', [
                    'notifications' => '<strong>'.__('Notifications').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::UserMenuOpen),
            TourStep::make(
                'member.user-menu.help',
                __('Help'),
                __('Open :help anytime for walkthroughs of this site. You can start or replay them from here.', [
                    'help' => '<strong>'.__('Help').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::UserMenuOpen),
            TourStep::make(
                'member.dashboard.help',
                __('Help when you need it'),
                __('When a page has a new walkthrough, a :help button also appears in the top bar. Tap it to open Help now.', [
                    'help' => '<strong>'.__('Help').'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'member.help.auto-start',
                __('Automatic tours'),
                __('Tours can start automatically the first time you open a page. Turn that off with :preference. You can still start or replay tours from Help whenever you like.', [
                    'preference' => '<strong>'.__('Automatically start tours').'</strong>',
                ]),
                'top',
            )->ensure(TourEnsure::HelpModalOpen)->allowPageInteraction(),
        ];
    }
}
