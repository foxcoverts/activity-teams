<?php

namespace App\Tours\Member;

use App\Filament\Member\Resources\Keys\Pages\ListKeys as MemberListKeys;
use App\Filament\Teams\Resources\Keys\Pages\ListKeys as TeamsListKeys;
use App\Models\Key;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class PassKeyTour implements Tour
{
    public const KEY = 'member.pass-key';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 60;
    }

    public function label(): string
    {
        return __('Pass a key');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'transfer',
            'hand over key',
            'pass key',
        ];
    }

    /**
     * Member My keys first — Help “Open page” stays /keys. Teams list is a
     * parallel start (same Pass action); steps are unscoped so either page runs
     * the full walkthrough without handing off to the other list.
     *
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MemberListKeys::class,
            TeamsListKeys::class,
        ];
    }

    public function autoStart(): bool
    {
        return true;
    }

    public function isOffered(User $user): bool
    {
        // Eligible members may hold keys later — only list the tour once they do.
        // (My keys nav is already hidden while empty; do not tease Open page either.)
        return $user->keys()->exists();
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        if ($pageClass === TeamsListKeys::class) {
            $tenant = Filament::getTenant();

            if (! $tenant instanceof Team) {
                return false;
            }

            return Key::query()
                ->relevantTo($tenant)
                ->get()
                ->contains(fn (Key $key): bool => $user->can('pass', $key) && $key->passRecipients()->isNotEmpty());
        }

        return Key::query()
            ->where('holder_id', $user->getKey())
            ->get()
            ->contains(fn (Key $key): bool => $user->can('pass', $key) && $key->passRecipients()->isNotEmpty());
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a key you can pass to another member.');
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
                __('Keys'),
                __('Keys show here. Pass hands one to another member or returns it to the cupboard.'),
            ),
            TourStep::make(
                'member.keys.list',
                __('The list'),
                __('Each key appears in this list — Pass is on the row when you can move it.'),
                'bottom',
            ),
            TourStep::make(
                'member.keys.pass',
                __('Pass'),
                __('Use :pass on a row — you do not need to open the key first.', [
                    'pass' => '<strong>'.__('Pass').'</strong>',
                ]),
                'left',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::softModal(
                TourEnsure::PassModalOpen,
                __('Who receives it'),
                __('Choose who has it next, or return it to the cupboard. Stop before confirming if you are only exploring — Confirm really passes the key.'),
                'bottom',
            ),
            TourStep::make(
                null,
                __('Done'),
                __('After a real pass, the holder updates. Find keys under :keys in the menu.', [
                    'keys' => '<strong>'.__('Keys').'</strong>',
                ]),
            )->ensure(TourEnsure::ModalClosed),
        ];
    }
}
