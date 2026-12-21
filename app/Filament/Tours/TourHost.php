<?php

namespace App\Filament\Tours;

use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\HelpCatalogue;
use App\Tours\TourCompletions;
use App\Tours\TourNavigator;
use App\Tours\TourRegistry;
use App\Tours\TourStep;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class TourHost extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public bool $toursAutoStart = true;

    /** Keeps the Help shortcut mounted while Driver.js is running (e.g. after Replay). */
    public ?string $activeTourKey = null;

    /** Dormant mid-tour progress (client sessionStorage mirrored for Help / shortcut). */
    public ?string $dormantTourKey = null;

    public ?int $dormantStepIndex = null;

    /**
     * Filament page class for the browser URL. Kept across Livewire updates because
     * Help opens on the livewire.update route, which is not the page itself.
     *
     * @var class-string|null
     */
    public ?string $pageClass = null;

    /** @var class-string|null Override for tests when no HTTP route is bound. */
    public ?string $pageClassOverride = null;

    public function mount(TourCompletions $completions, TourRegistry $registry): void
    {
        $this->refreshPageClass();

        $user = $this->user();

        if (! $user instanceof User) {
            return;
        }

        $this->toursAutoStart = (bool) $user->tours_auto_start;

        $next = $registry->nextAutoStart($user, $this->currentPageClass(), $completions);

        // Wait for Vite tours.js — mount scripts can run before bootstrapAppTour exists.
        $this->js(
            '(function(context,component){var run=function(){window.bootstrapAppTour(context,component)};'
            .'if(typeof window.bootstrapAppTour==="function"){run();return;}'
            .'var n=0,t=setInterval(function(){n++;if(typeof window.bootstrapAppTour==="function"){clearInterval(t);run()}'
            .'else if(n>250){clearInterval(t)}},20)})('
            .json_encode([
                'pageClass' => $this->currentPageClass(),
                'autoStart' => $next instanceof Tour ? $this->tourPayload($next) : null,
            ])
            .', $wire)',
        );
    }

    public function hydrate(): void
    {
        $this->refreshPageClass();
    }

    public function render(): View
    {
        return view('filament.tours.tour-host', [
            'showShortcut' => $this->shouldShowShortcut(),
        ]);
    }

    public function shouldShowShortcut(): bool
    {
        if ($this->activeTourKey !== null || $this->dormantTourKey !== null) {
            return true;
        }

        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }

        return resolve(TourRegistry::class)
            ->unplayedForPage($user, $this->currentPageClass(), resolve(TourCompletions::class))
            ->isNotEmpty();
    }

    #[On('tours-open-help')]
    public function openHelp(): void
    {
        $this->mountAction('help');
    }

    public function helpAction(): Action
    {
        return Action::make('help')
            ->label(__('Help'))
            ->modalHeading(__('Help'))
            ->modalIcon(Heroicon::OutlinedQuestionMarkCircle)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->modalContent(fn (): View => view('filament.tours.help-modal', $this->helpViewData()));
    }

    /**
     * @return array{
     *     unplayed: list<array{key: string, label: string, available: bool, unavailableHint: ?string, recoveryUrl: ?string, recoveryLabel: string}>,
     *     played: list<array{key: string, label: string, available: bool, unavailableHint: ?string, recoveryUrl: ?string, recoveryLabel: string}>,
     *     other: list<array{key: string, label: string, url: ?string, finished: bool, available: bool, unavailableHint: ?string, recoveryUrl: ?string, recoveryLabel: string}>,
     *     dormantTourKey: ?string,
     * }
     */
    private function helpViewData(): array
    {
        $user = $this->user();
        $pageClass = $this->currentPageClass();

        if (! $user instanceof User) {
            return [
                'unplayed' => [],
                'played' => [],
                'other' => [],
                'dormantTourKey' => $this->dormantTourKey,
            ];
        }

        return [
            ...resolve(HelpCatalogue::class)->viewData($user, $pageClass),
            'dormantTourKey' => $this->dormantTourKey,
        ];
    }

    public function startTour(string $key): void
    {
        $user = $this->user();
        $tour = resolve(TourRegistry::class)->find($key);
        $pageClass = $this->currentPageClass();
        $navigator = resolve(TourNavigator::class);

        if (! $user instanceof User || $tour === null) {
            return;
        }

        if (! $tour->isAvailable($user, $pageClass)) {
            return;
        }

        resolve(TourCompletions::class)->forget($user, $key);
        $this->clearDormantProgress();
        $this->closeHelpModal();

        // Off the tour’s pages (Help “Other pages” → Start): hand off to an entry
        // page so the walkthrough does not mount on the wrong screen.
        // Empty pages() matches every page — run in place (notification bell, etc.).
        if (! $navigator->matchesPage($tour, $pageClass)) {
            $entry = $navigator->tourEntry($tour, $user, $pageClass);

            if ($entry === null) {
                return;
            }

            $this->js(
                '(function(payload){var run=function(){window.beginAppTourHandoff(payload)};'
                .'if(typeof window.beginAppTourHandoff==="function"){run();return;}'
                .'var n=0,t=setInterval(function(){n++;if(typeof window.beginAppTourHandoff==="function"){clearInterval(t);run()}'
                .'else if(n>250){clearInterval(t)}},20)})('
                .json_encode([
                    'key' => $tour->key(),
                    'stepIndex' => $navigator->firstStepIndexForPage($tour, $entry['pageClass']),
                    'expectedPage' => $entry['pageClass'],
                    'expectedPages' => $tour->pages(),
                    'url' => $entry['url'],
                ])
                .')',
            );

            return;
        }

        $this->dispatchTour($tour);
    }

    public function resumeTour(string $key, int $stepIndex = 0, ?string $clientPageClass = null): void
    {
        $user = $this->user();
        $tour = resolve(TourRegistry::class)->find($key);

        // Livewire update requests are not the Filament page route — trust the
        // browser page class from bootstrap / Help when provided.
        if (is_string($clientPageClass) && $clientPageClass !== '') {
            $this->pageClass = $clientPageClass;
        }

        $pageClass = $this->currentPageClass();

        if (! $user instanceof User || $tour === null) {
            $this->js('window.clearAppTourProgress()');
            $this->clearDormantProgress();

            return;
        }

        if (! resolve(TourNavigator::class)->matchesPage($tour, $pageClass) || ! $tour->isAvailable($user, $pageClass)) {
            $this->js('window.clearAppTourProgress()');
            $this->clearDormantProgress();

            return;
        }

        $this->clearDormantProgress();
        $this->closeHelpModal();
        $this->dispatchTour($tour, max(0, $stepIndex));
    }

    public function dismissTour(string $key): void
    {
        $user = $this->user();
        $tour = resolve(TourRegistry::class)->find($key);

        if (! $user instanceof User || $tour === null) {
            return;
        }

        resolve(TourCompletions::class)->skip($user, $key);
        $this->clearActiveTour($key);
        $this->clearDormantProgress();
        $this->js('window.clearAppTourProgress()');
        $this->closeHelpModal();

        Notification::make()
            ->title(__('Tour dismissed'))
            ->success()
            ->send();
    }

    private function closeHelpModal(): void
    {
        if ($this->getMountedActions() !== []) {
            $this->unmountAction();
        }
    }

    public function replayTour(string $key): void
    {
        $this->startTour($key);
    }

    public function tourFinished(string $key): void
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return;
        }

        resolve(TourCompletions::class)->complete($user, $key);
        $this->clearActiveTour($key);
        $this->clearDormantProgress();
        $this->js('window.clearAppTourProgress()');
    }

    public function tourSkipped(string $key): void
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return;
        }

        resolve(TourCompletions::class)->skip($user, $key);
        $this->clearActiveTour($key);
        $this->clearDormantProgress();
        $this->js('window.clearAppTourProgress()');
    }

    public function updatedToursAutoStart(bool $value): void
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return;
        }

        $user->forceFill(['tours_auto_start' => $value])->save();
    }

    private function dispatchTour(Tour $tour, ?int $startIndex = null): void
    {
        $this->activeTourKey = $tour->key();

        $payload = $this->tourPayload($tour);
        $startArg = $startIndex === null ? 'null' : (string) $startIndex;

        // Livewire morphs the top bar (Help shortcut) before queued JS runs; Driver.js
        // also waits briefly for step targets that appear with that refresh.
        $this->js(
            'window.runAppTour('.json_encode($payload).', $wire, '.$startArg.')',
        );
    }

    /**
     * @return array{
     *     key: string,
     *     pageClass: ?string,
     *     overlayClickBehavior: string,
     *     entryPages: list<class-string>,
     *     steps: list<array<string, mixed>>,
     * }
     */
    private function tourPayload(Tour $tour): array
    {
        return [
            'key' => $tour->key(),
            'pageClass' => $this->currentPageClass(),
            'overlayClickBehavior' => $tour->overlayClickBehavior()->value,
            'entryPages' => method_exists($tour, 'entryPages') ? $tour->entryPages() : [],
            'steps' => array_map(
                fn (TourStep $step): array => $step->toArray(),
                $tour->steps(),
            ),
        ];
    }

    private function clearActiveTour(string $key): void
    {
        if ($this->activeTourKey === $key) {
            $this->activeTourKey = null;
        }
    }

    private function clearDormantProgress(): void
    {
        $this->dormantTourKey = null;
        $this->dormantStepIndex = null;
    }

    private function currentPageClass(): ?string
    {
        return $this->pageClassOverride ?? $this->pageClass;
    }

    private function refreshPageClass(): void
    {
        if ($this->pageClassOverride !== null) {
            $this->pageClass = $this->pageClassOverride;

            return;
        }

        $navigator = resolve(TourNavigator::class);

        $detected = $navigator->pageClassFromRoute(request()->route())
            ?? $navigator->pageClassFromUrl(request()->headers->get('Referer'));

        if ($detected !== null) {
            $this->pageClass = $detected;
        }
    }

    private function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
