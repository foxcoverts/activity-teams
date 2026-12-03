<?php

namespace App\Filament\Tours;

use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourCompletions;
use App\Tours\TourRegistry;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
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

        if ($user === null) {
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

        if ($user === null) {
            return false;
        }

        return app(TourRegistry::class)
            ->unplayedForPage($user, $this->currentPageClass(), app(TourCompletions::class))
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
            ->modalDescription(__('Walkthroughs for this site. Replay anytime.'))
            ->modalIcon(Heroicon::OutlinedQuestionMarkCircle)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->modalContent(fn (): View => view('filament.tours.help-modal', $this->helpViewData()));
    }

    /**
     * @return array{
     *     unplayed: list<array{key: string, label: string, available: bool}>,
     *     played: list<array{key: string, label: string, available: bool}>,
     *     other: list<array{key: string, label: string, url: ?string, finished: bool, available: bool}>,
     *     dormantTourKey: ?string,
     * }
     */
    private function helpViewData(): array
    {
        $user = $this->user();
        $registry = app(TourRegistry::class);
        $completions = app(TourCompletions::class);
        $pageClass = $this->currentPageClass();

        if ($user === null) {
            return [
                'unplayed' => [],
                'played' => [],
                'other' => [],
                'dormantTourKey' => $this->dormantTourKey,
            ];
        }

        $finishedKeys = $completions->forUser($user)->keys()->all();

        return [
            // Include unavailable unfinished tours so Help does not hide them on this page.
            // Still omit tours that are not offered to this user at all.
            'unplayed' => $registry->unfinishedForPage($user, $pageClass, $completions)
                ->filter(fn (Tour $tour): bool => $tour->isOffered($user))
                ->map(fn (Tour $tour): array => $this->helpTourRow($tour, $user, $pageClass))
                ->all(),
            'played' => $registry->playedForPage($user, $pageClass, $completions)
                ->filter(fn (Tour $tour): bool => $tour->isOffered($user))
                ->map(fn (Tour $tour): array => $this->helpTourRow($tour, $user, $pageClass))
                ->all(),
            'other' => $registry->otherTours($user, $pageClass)
                ->map(fn (Tour $tour): array => [
                    ...$this->helpTourRow($tour, $user, $pageClass),
                    'url' => $this->tourUrl($tour, $user, $pageClass),
                    'finished' => in_array($tour->key(), $finishedKeys, true),
                ])
                ->all(),
            'dormantTourKey' => $this->dormantTourKey,
        ];
    }

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     available: bool,
     *     unavailableHint: ?string,
     *     recoveryUrl: ?string,
     *     recoveryLabel: string,
     * }
     */
    private function helpTourRow(Tour $tour, User $user, ?string $pageClass): array
    {
        $available = $tour->isAvailable($user, $pageClass);

        return [
            'key' => $tour->key(),
            'label' => $tour->label(),
            'available' => $available,
            'unavailableHint' => $available ? null : $this->unavailableHint($tour, $user, $pageClass),
            'recoveryUrl' => $available ? null : $this->recoveryUrl($tour, $user, $pageClass),
            'recoveryLabel' => $this->recoveryLabel($tour),
        ];
    }

    private function unavailableHint(Tour $tour, User $user, ?string $pageClass): string
    {
        if (method_exists($tour, 'unavailableHint')) {
            $hint = $tour->unavailableHint($user, $pageClass);

            if (is_string($hint) && $hint !== '') {
                return $hint;
            }
        }

        return __('Not available on this page');
    }

    private function recoveryUrl(Tour $tour, User $user, ?string $pageClass): ?string
    {
        if (method_exists($tour, 'recoveryUrl')) {
            $url = $tour->recoveryUrl($user, $pageClass);

            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        return null;
    }

    private function recoveryLabel(Tour $tour): string
    {
        if (method_exists($tour, 'recoveryLabel')) {
            $label = $tour->recoveryLabel();

            if (is_string($label) && $label !== '') {
                return $label;
            }
        }

        return __('Open page');
    }

    public function startTour(string $key): void
    {
        $user = $this->user();
        $tour = app(TourRegistry::class)->find($key);
        $pageClass = $this->currentPageClass();

        if ($user === null || $tour === null) {
            return;
        }

        if (! $tour->isAvailable($user, $pageClass)) {
            return;
        }

        app(TourCompletions::class)->forget($user, $key);
        $this->clearDormantProgress();
        $this->closeHelpModal();

        // Off the tour’s pages (Help “Other pages” → Start): hand off to an entry
        // page so the walkthrough does not mount on the wrong screen.
        if ($pageClass === null || ! in_array($pageClass, $tour->pages(), true)) {
            $entry = $this->tourEntry($tour, $user, $pageClass);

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
                    'stepIndex' => $this->firstStepIndexForPage($tour, $entry['pageClass']),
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
        $tour = app(TourRegistry::class)->find($key);

        // Livewire update requests are not the Filament page route — trust the
        // browser page class from bootstrap / Help when provided.
        if (is_string($clientPageClass) && $clientPageClass !== '') {
            $this->pageClass = $clientPageClass;
        }

        $pageClass = $this->currentPageClass();

        if ($user === null || $tour === null) {
            $this->js('window.clearAppTourProgress()');
            $this->clearDormantProgress();

            return;
        }

        if (! in_array($pageClass, $tour->pages(), true) || ! $tour->isAvailable($user, $pageClass)) {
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
        $tour = app(TourRegistry::class)->find($key);

        if ($user === null || $tour === null) {
            return;
        }

        app(TourCompletions::class)->skip($user, $key);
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

        if ($user === null) {
            return;
        }

        app(TourCompletions::class)->complete($user, $key);
        $this->clearActiveTour($key);
        $this->clearDormantProgress();
        $this->js('window.clearAppTourProgress()');
    }

    public function tourSkipped(string $key): void
    {
        $user = $this->user();

        if ($user === null) {
            return;
        }

        app(TourCompletions::class)->skip($user, $key);
        $this->clearActiveTour($key);
        $this->clearDormantProgress();
        $this->js('window.clearAppTourProgress()');
    }

    public function updatedToursAutoStart(bool $value): void
    {
        $user = $this->user();

        if ($user === null) {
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
                fn ($step): array => $step->toArray(),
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

    /**
     * First step that belongs on $pageClass (null page = any page).
     */
    private function firstStepIndexForPage(Tour $tour, string $pageClass): int
    {
        foreach ($tour->steps() as $index => $step) {
            if ($step->page === null || $step->page === $pageClass) {
                return $index;
            }
        }

        return 0;
    }

    private function tourUrl(Tour $tour, User $user, ?string $pageClass): ?string
    {
        // Prefer a tour-specific destination (e.g. a booking that satisfies gating).
        $recovery = $this->recoveryUrl($tour, $user, $pageClass);

        if ($recovery !== null) {
            return $recovery;
        }

        // Help “Open page” uses pages()[0] — may differ from Start’s entryPages().
        return $this->urlForPage($tour->pages()[0] ?? null);
    }

    /**
     * Resolve a start URL and the page class that URL actually serves (keeps
     * handoff expectedPage aligned with the destination).
     *
     * @return array{url: string, pageClass: class-string}|null
     */
    private function tourEntry(Tour $tour, User $user, ?string $pageClass): ?array
    {
        $recovery = $this->recoveryUrl($tour, $user, $pageClass);
        $recoveryPage = $tour->pages()[0] ?? null;

        if ($recovery !== null && is_string($recoveryPage) && $recoveryPage !== '') {
            return [
                'url' => $recovery,
                'pageClass' => $recoveryPage,
            ];
        }

        /** @var list<class-string> $candidates */
        $candidates = method_exists($tour, 'entryPages') && $tour->entryPages() !== []
            ? $tour->entryPages()
            : array_values(array_filter([$tour->pages()[0] ?? null]));

        foreach ($candidates as $candidate) {
            $url = $this->urlForPage($candidate);

            if ($url === null) {
                continue;
            }

            return [
                'url' => $url,
                'pageClass' => $candidate,
            ];
        }

        return null;
    }

    /**
     * @param  class-string|null  $pageClass
     */
    private function urlForPage(?string $pageClass): ?string
    {
        if ($pageClass === null || $pageClass === '' || ! method_exists($pageClass, 'getUrl')) {
            return null;
        }

        foreach ($this->panelOrderForPage($pageClass) as $panelId) {
            try {
                $url = $panelId === 'teams'
                    ? $pageClass::getUrl(panel: $panelId, tenant: Filament::getTenant())
                    : $pageClass::getUrl(panel: $panelId);
            } catch (\Throwable) {
                continue;
            }

            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        return null;
    }

    /**
     * Prefer the panel that owns the page class. Asking Member\ListKeys for a
     * teams-panel URL wrongly yields /teams/{tenant}/keys (403 for non-managers).
     *
     * @param  class-string  $pageClass
     * @return list<string>
     */
    private function panelOrderForPage(string $pageClass): array
    {
        $current = filament()->getCurrentPanel()?->getId() ?? 'member';

        $home = match (true) {
            str_contains($pageClass, '\\Filament\\Member\\') => 'member',
            str_contains($pageClass, '\\Filament\\Teams\\') => 'teams',
            str_contains($pageClass, '\\Filament\\Admin\\') => 'admin',
            default => $current,
        };

        return array_values(array_unique([$home, $current, 'member', 'teams', 'admin']));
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

        $detected = $this->pageClassFromRoute(request()->route())
            ?? $this->pageClassFromUrl(request()->headers->get('Referer'));

        if ($detected !== null) {
            $this->pageClass = $detected;
        }
    }

    private function pageClassFromRoute(?Route $route): ?string
    {
        $controller = $route?->getControllerClass();

        if (! is_string($controller) || $controller === '' || ! is_subclass_of($controller, Page::class)) {
            return null;
        }

        return $controller;
    }

    private function pageClassFromUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return null;
        }

        try {
            $route = app('router')->getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }

        return $this->pageClassFromRoute($route);
    }

    private function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
