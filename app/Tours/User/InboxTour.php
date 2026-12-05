<?php

namespace App\Tours\User;

use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class InboxTour implements Tour
{
    public const KEY = 'user.inbox';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 30;
    }

    public function label(): string
    {
        return __('Your inbox');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'notifications',
            'notices',
            'messages',
            'inbox',
            'bell',
            'rsvp',
        ];
    }

    /**
     * Empty = every Filament page (notification bell is global chrome).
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
        return $user->unreadNotifications()->exists();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs an unread notice in your inbox.');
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
                __('Your inbox'),
                __('Notices from bookings and the team land here so you do not have to dig through email. The notification bell is the quick way in.'),
            ),
            TourStep::make(
                'member.header.inbox',
                __('Notification bell'),
                __('When something is waiting, the bell glows and shows a badge. Tap it to open the panel.'),
                'bottom',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'member.header.inbox-list',
                __('A notice'),
                __('Each notice shows a title, short description, and when it arrived. Booking and task invites include respond buttons under the description.'),
                'bottom',
            )->ensure(TourEnsure::NotificationCentreOpen),
            TourStep::make(
                'member.header.inbox-mark-all-read',
                __('Mark read'),
                __('Use :mark_all when you are caught up, or tap a notice’s icon to mark that one read. Opening a notice also marks it read.', [
                    'mark_all' => '<strong>'.__('Mark all read').'</strong>',
                ]),
                'bottom',
            )->ensure(TourEnsure::NotificationCentreOpen)->skipIfMissing(),
            TourStep::make(
                'member.header.inbox-open',
                __('Full inbox'),
                __(':open_inbox at the bottom of the panel opens the full list for history and bulk select.', [
                    'open_inbox' => '<strong>'.__('Open inbox').'</strong>',
                ]),
            )->ensure(TourEnsure::NotificationCentreOpen),
        ];
    }
}
