<?php

namespace App\Filament\Tours;

use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourCompletions;
use App\Tours\TourRegistry;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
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

        $tour = $registry->nextAutoStart($user, $this->currentPageClass(), $completions);

        if ($tour instanceof Tour) {
            $this->dispatchTour($tour);
        }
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
        if ($this->activeTourKey !== null) {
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
     *     unplayed: list<array{key: string, label: string}>,
     *     played: list<array{key: string, label: string, available: bool}>,
     *     other: list<array{key: string, label: string, url: ?string, finished: bool, available: bool}>,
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
            ];
        }

        $finishedKeys = $completions->forUser($user)->keys()->all();

        return [
            'unplayed' => $registry->unplayedForPage($user, $pageClass, $completions)
                ->map(fn (Tour $tour): array => [
                    'key' => $tour->key(),
                    'label' => $tour->label(),
                ])
                ->all(),
            'played' => $registry->playedForPage($user, $pageClass, $completions)
                ->map(fn (Tour $tour): array => [
                    'key' => $tour->key(),
                    'label' => $tour->label(),
                    'available' => $tour->isAvailable($user, $pageClass),
                ])
                ->all(),
            'other' => $registry->otherTours($user, $pageClass)
                ->map(fn (Tour $tour): array => [
                    'key' => $tour->key(),
                    'label' => $tour->label(),
                    'url' => $this->tourUrl($tour),
                    'finished' => in_array($tour->key(), $finishedKeys, true),
                    'available' => $tour->isAvailable($user, $pageClass),
                ])
                ->all(),
        ];
    }

    public function startTour(string $key): void
    {
        $user = $this->user();
        $tour = app(TourRegistry::class)->find($key);

        if ($user === null || $tour === null) {
            return;
        }

        if (! $tour->isAvailable($user, $this->currentPageClass())) {
            return;
        }

        app(TourCompletions::class)->forget($user, $key);
        $this->closeHelpModal();
        $this->dispatchTour($tour);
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
    }

    public function tourSkipped(string $key): void
    {
        $user = $this->user();

        if ($user === null) {
            return;
        }

        app(TourCompletions::class)->skip($user, $key);
        $this->clearActiveTour($key);
    }

    public function updatedToursAutoStart(bool $value): void
    {
        $user = $this->user();

        if ($user === null) {
            return;
        }

        $user->forceFill(['tours_auto_start' => $value])->save();
    }

    private function dispatchTour(Tour $tour): void
    {
        $this->activeTourKey = $tour->key();

        $payload = [
            'key' => $tour->key(),
            'overlayClickBehavior' => $tour->overlayClickBehavior(),
            'steps' => array_map(
                fn ($step): array => $step->toArray(),
                $tour->steps(),
            ),
        ];

        // Livewire morphs the top bar (Help shortcut) before queued JS runs; Driver.js
        // also waits briefly for step targets that appear with that refresh.
        $this->js(
            'window.runAppTour('.json_encode($payload).', $wire)',
        );
    }

    private function clearActiveTour(string $key): void
    {
        if ($this->activeTourKey === $key) {
            $this->activeTourKey = null;
        }
    }

    private function tourUrl(Tour $tour): ?string
    {
        $pageClass = $tour->pages()[0] ?? null;

        if ($pageClass === null || ! method_exists($pageClass, 'getUrl')) {
            return null;
        }

        try {
            return $pageClass::getUrl(panel: 'member');
        } catch (\Throwable) {
            return null;
        }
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
