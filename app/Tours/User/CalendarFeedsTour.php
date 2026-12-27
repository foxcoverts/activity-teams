<?php

declare(strict_types=1);

namespace App\Tours\User;

use App\Filament\Member\Pages\Feeds;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class CalendarFeedsTour implements Tour
{
    public const KEY = 'user.calendar-feeds';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 90;
    }

    public function label(): string
    {
        return __('Feeds');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'ical',
            'google calendar',
            'outlook',
            'sync',
            'subscribe',
            'feeds',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            Feeds::class,
        ];
    }

    public function autoStart(): bool
    {
        return false;
    }

    public function isOffered(User $user): bool
    {
        return true;
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        return $pageClass === Feeds::class;
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('Open Feeds to take this tour.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        try {
            return Feeds::getUrl(panel: 'member');
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open Feeds');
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
                __('Feeds'),
                __('Subscribe to calendar and news feeds from your account. Treat the links like passwords.'),
            ),
            TourStep::make(
                'member.feeds.calendar',
                __('Calendar'),
                __('Copy a link into your calendar app. :everything includes bookings and tasks you can see; :rota is your own bookings and assigned tasks.', [
                    'everything' => '<strong>'.__('Everything').'</strong>',
                    'rota' => '<strong>'.__('My rota').'</strong>',
                ]),
                'bottom',
            ),
            TourStep::make(
                'member.feeds.rota',
                __('My rota'),
                __('Use :rota when you only want sessions you can help with and tasks assigned to you, including ones still waiting for your response.', [
                    'rota' => '<strong>'.__('My rota').'</strong>',
                ]),
                'bottom',
            ),
            TourStep::make(
                'member.feeds.news',
                __('News'),
                __('Atom and RSS links work in a news reader for team announcements.'),
                'bottom',
            ),
            TourStep::make(
                null,
                __('Done'),
                __('Regenerate links from the header if a link may have been shared by mistake — old subscriptions will stop working.'),
            ),
        ];
    }
}
