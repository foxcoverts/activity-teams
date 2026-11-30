<?php

namespace App\Tours\Member;

use App\Filament\Member\Pages\Dashboard;
use App\Tours\Contracts\Tour;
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
                'member.dashboard.help',
                __('Help is nearby'),
                __('When a page has a new walkthrough, a Help button appears in the top bar. You can also open Help anytime from the user menu.'),
                'bottom',
            ),
            TourStep::make(
                null,
                __('Automatic tours'),
                __('Tours can start automatically the first time you open a page. Turn that off from :help → :preference. You can still start or replay tours from the Help menu.', [
                    'help' => '<strong>'.__('Help').'</strong>',
                    'preference' => '<strong>'.__('Automatically start tours').'</strong>',
                ]),
            ),
        ];
    }
}
