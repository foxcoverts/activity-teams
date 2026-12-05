<?php

namespace App\Tours\Member;

use App\Filament\Member\Pages\Dashboard as MemberDashboardPage;
use App\Filament\Member\Resources\Inbox\Pages\ListNotifications;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class InboxTour implements Tour
{
    public const KEY = 'member.inbox';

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
        ];
    }

    /**
     * Inbox list first — Help “Open page” lands here. Start still hands off via
     * entryPages() to Home where the walkthrough begins.
     *
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ListNotifications::class,
            MemberDashboardPage::class,
        ];
    }

    /**
     * @return list<class-string>
     */
    public function entryPages(): array
    {
        return [
            MemberDashboardPage::class,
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
                __('Notices from bookings and the team land here so you do not have to dig through email. Reach Inbox from Home, the header envelope, or :inbox in the menu.', [
                    'inbox' => '<strong>'.__('Inbox').'</strong>',
                ]),
            )->page(MemberDashboardPage::class),
            TourStep::make(
                'member.dashboard.inbox-open',
                __('Open Inbox'),
                __('Open the full list to catch up. Tap :open when you are ready.', [
                    'open' => '<strong>'.__('Open inbox').'</strong>',
                ]),
                'bottom',
            )->page(MemberDashboardPage::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'member.inbox.list',
                __('A notice'),
                __('Unread notices appear at the top with the title and when they arrived.'),
                'bottom',
            )->page(ListNotifications::class),
            TourStep::make(
                'member.inbox.mark-all-read',
                __('Mark read'),
                __('Clear the badge with :mark_all when you are caught up. Opening a notice also marks it read.', [
                    'mark_all' => '<strong>'.__('Mark all read').'</strong>',
                ]),
                'bottom',
            )->page(ListNotifications::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                null,
                __('Done'),
                __('The badge clears as you catch up. Home’s unread block and the header envelope appear when something new arrives.'),
            )->page(ListNotifications::class),
        ];
    }
}
