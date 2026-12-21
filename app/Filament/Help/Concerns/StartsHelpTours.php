<?php

namespace App\Filament\Help\Concerns;

use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourCompletions;
use App\Tours\TourNavigator;
use App\Tours\TourRegistry;
use Filament\Notifications\Notification;

trait StartsHelpTours
{
    public bool $toursAutoStart = true;

    public ?string $dormantTourKey = null;

    public ?int $dormantStepIndex = null;

    public function bootStartsHelpTours(): void
    {
        $user = $this->helpUser();

        if ($user !== null) {
            $this->toursAutoStart = (bool) $user->tours_auto_start;
        }
    }

    public function startTour(string $key): void
    {
        $this->beginTour($key);
    }

    public function replayTour(string $key): void
    {
        $this->beginTour($key);
    }

    public function resumeTour(string $key, int $stepIndex = 0, ?string $clientPageClass = null): void
    {
        $user = $this->helpUser();
        $tour = resolve(TourRegistry::class)->find($key);
        $navigator = resolve(TourNavigator::class);

        if ($user === null || $tour === null) {
            return;
        }

        $contextPageClass = is_string($clientPageClass) && $clientPageClass !== ''
            ? $clientPageClass
            : $this->helpContextPageClass();

        $entry = $navigator->startEntryFromContext(
            $tour,
            $user,
            $contextPageClass,
            $this->helpContextUrl(),
        );

        if ($entry === null || ! $tour->isAvailable($user, $entry['pageClass'])) {
            return;
        }

        resolve(TourCompletions::class)->forget($user, $key);

        $this->js(
            '(function(payload){var run=function(){window.beginAppTourHandoff(payload)};'
            .'if(typeof window.beginAppTourHandoff==="function"){run();return;}'
            .'var n=0,t=setInterval(function(){n++;if(typeof window.beginAppTourHandoff==="function"){clearInterval(t);run()}'
            .'else if(n>250){clearInterval(t)}},20)})('
            .json_encode([
                'key' => $tour->key(),
                'stepIndex' => max(0, $stepIndex),
                'expectedPage' => $entry['pageClass'],
                'expectedPages' => $tour->pages(),
                'url' => $entry['url'],
            ])
            .')',
        );
    }

    public function dismissTour(string $key): void
    {
        $user = $this->helpUser();
        $tour = resolve(TourRegistry::class)->find($key);

        if ($user === null || $tour === null) {
            return;
        }

        resolve(TourCompletions::class)->skip($user, $key);
        $this->dormantTourKey = null;
        $this->dormantStepIndex = null;
        $this->js('window.clearAppTourProgress()');

        Notification::make()
            ->title(__('Tour dismissed'))
            ->success()
            ->send();
    }

    public function updatedToursAutoStart(bool $value): void
    {
        $user = $this->helpUser();

        if ($user === null) {
            return;
        }

        $user->forceFill(['tours_auto_start' => $value])->save();
    }

    private function beginTour(string $key): void
    {
        $user = $this->helpUser();
        $tour = resolve(TourRegistry::class)->find($key);
        $navigator = resolve(TourNavigator::class);

        if ($user === null || $tour === null) {
            return;
        }

        $contextPageClass = $this->helpContextPageClass();
        $entry = $navigator->startEntryFromContext(
            $tour,
            $user,
            $contextPageClass,
            $this->helpContextUrl(),
        );

        if ($entry === null || ! $tour->isAvailable($user, $entry['pageClass'])) {
            return;
        }

        resolve(TourCompletions::class)->forget($user, $key);
        $this->dormantTourKey = null;
        $this->dormantStepIndex = null;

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
    }

    protected function helpUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return class-string|null
     */
    protected function helpContextPageClass(): ?string
    {
        return resolve(TourNavigator::class)->contextPageClassFromReferer();
    }

    protected function helpContextUrl(): ?string
    {
        $referer = request()->headers->get('Referer');

        return is_string($referer) && $referer !== '' ? $referer : null;
    }

    /**
     * Availability / hints for Help pages use Referer when present, else the
     * tour’s intended entry page — never the Help resource page class.
     *
     * @return class-string|null
     */
    protected function helpAvailabilityPageClass(Tour $tour): ?string
    {
        $context = $this->helpContextPageClass();
        $navigator = resolve(TourNavigator::class);

        if ($navigator->matchesPage($tour, $context)) {
            return $context;
        }

        $user = $this->helpUser();

        if ($user === null) {
            return $tour->pages()[0] ?? $context;
        }

        return $navigator->tourEntry($tour, $user, $context)['pageClass'] ?? ($tour->pages()[0] ?? $context);
    }
}
