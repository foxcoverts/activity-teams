<?php

declare(strict_types=1);

namespace App\Tours\Member;

use App\Filament\Member\Pages\Logbook;
use App\Models\User;
use App\Support\Logbook as LogbookSupport;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class LogbookTour implements Tour
{
    public const KEY = 'member.logbook';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 68;
    }

    public function label(): string
    {
        return __('Your logbook');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'csv',
            'experience',
            'export',
            'outstanding',
            'pdf',
            'permit',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            Logbook::class,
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
        if ($pageClass !== Logbook::class) {
            return false;
        }

        return resolve(LogbookSupport::class)->outstandingCount($user) > 0;
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs an accepted session waiting on your logbook.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        try {
            return Logbook::getUrl(panel: 'member');
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open logbook');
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
        $add = __('Add');
        $ignore = __('Ignore');
        $addSession = __('Add session');
        $export = __('Export');
        $logbook = __('Logbook');

        return [
            TourStep::make(
                null,
                __('Your logbook'),
                __('Keep a personal record of accepted sessions for permit-facing history. This is separate from a session debrief on the booking.'),
            )->page(Logbook::class),
            TourStep::make(
                'member.logbook.outstanding',
                __('Outstanding'),
                __('Accepted sessions waiting to be added or ignored show here once their day arrives.'),
                'bottom',
            )->page(Logbook::class),
            TourStep::make(
                'member.logbook.add',
                $add,
                __('Use :add to open the form for a session. Stop before saving if you are only exploring.', [
                    'add' => '<strong>'.$add.'</strong>',
                ]),
                'left',
            )->page(Logbook::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::softModal(
                TourEnsure::LogbookAddModalOpen,
                __('Add to logbook'),
                __('Fill in notes if you want them. Stop before :save if you are only exploring — it really adds the session.', [
                    'save' => '<strong>'.__('Save').'</strong>',
                ]),
            )->page(Logbook::class),
            TourStep::make(
                'member.logbook.ignore',
                $ignore,
                __('Use :ignore when you do not need a session in your log. Stop before confirming if you are only exploring.', [
                    'ignore' => '<strong>'.$ignore.'</strong>',
                ]),
                'left',
            )->page(Logbook::class)->allowPageInteraction()->advanceOn('click')->ensure(TourEnsure::ModalClosed),
            TourStep::softModal(
                TourEnsure::LogbookIgnoreModalOpen,
                __('Ignore this session?'),
                __('Stop before confirming — it really removes the session from Outstanding. You can still add it later if you change your mind.'),
            )->page(Logbook::class),
            TourStep::make(
                'member.logbook.saved',
                __('Saved log'),
                __('Sessions you have kept appear here. Open a row to view or edit; remove deletes it from your saved log.'),
                'top',
            )->page(Logbook::class)->ensure(TourEnsure::ModalClosed),
            TourStep::make(
                'member.logbook.add-session',
                $addSession,
                __('Use :add for sessions outside the site rota.', [
                    'add' => '<strong>'.$addSession.'</strong>',
                ]),
                'bottom',
            )->page(Logbook::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::softModal(
                TourEnsure::LogbookAddSessionModalOpen,
                __('Add session'),
                __('Enter the details, then stop before :save if you are only exploring.', [
                    'save' => '<strong>'.__('Save').'</strong>',
                ]),
            )->page(Logbook::class),
            TourStep::make(
                'member.logbook.export',
                $export,
                __('Download :csv or :pdf using the filters on the saved log. Optional :logbook email nudges stay off by default under Account → Notifications → Bookings.', [
                    'csv' => '<strong>'.__('CSV').'</strong>',
                    'pdf' => '<strong>'.__('PDF').'</strong>',
                    'logbook' => '<strong>'.$logbook.'</strong>',
                ]),
                'bottom',
            )->page(Logbook::class)->ensure(TourEnsure::ModalClosed),
        ];
    }
}
