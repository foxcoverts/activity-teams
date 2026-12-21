<?php

declare(strict_types=1);

namespace App\Tours\User;

use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class DashboardTour implements Tour
{
    public const KEY = 'user.dashboard';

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
            'account',
            'avatar',
            'dashboard',
            'help',
            'home',
            'overview',
            'profile',
            'user menu',
        ];
    }

    /**
     * Empty = every Filament page (account menu and Help are global chrome).
     *
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [];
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
                __('Your account menu and :help are available on every page. This walkthrough shows where to find them.', [
                    'help' => '<strong>'.__('Help').'</strong>',
                ]),
            ),
            TourStep::make(
                '.fi-user-menu-trigger',
                __('Your account'),
                __('Open your account menu to reach :account, and :help. Tap your avatar to open it.', [
                    'account' => '<strong>'.__('Account').'</strong>',
                    'help' => '<strong>'.__('Help').'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'member.user-menu.account',
                __('Account'),
                __('Update your details in :details, choose your emails in :notifications, and manage your password and sign-in in :security.', [
                    'details' => '<strong>'.__('Details').'</strong>',
                    'notifications' => '<strong>'.__('Notifications').'</strong>',
                    'security' => '<strong>'.__('Security').'</strong>',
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
            )->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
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
