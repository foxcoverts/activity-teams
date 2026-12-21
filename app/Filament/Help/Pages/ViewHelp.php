<?php

namespace App\Filament\Help\Pages;

use App\Filament\Help\Concerns\StartsHelpTours;
use App\Filament\Help\HelpResource;
use App\Models\HelpTopic;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\HelpCatalogue;
use App\Tours\TourCompletions;
use App\Tours\TourNavigator;
use App\Tours\TourRegistry;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property-read HelpTopic|string $record Tour key after mount (virtual — not Eloquent-backed).
 */
class ViewHelp extends ViewRecord
{
    use StartsHelpTours;

    protected static string $resource = HelpResource::class;

    protected string $view = 'filament.help.view-help';

    public function mount(int|string $record): void
    {
        $topic = $this->resolveRecord($record);

        $this->record = $topic;

        $this->authorizeAccess();

        // Keep the tour key only — Livewire ModelSynth would otherwise SELECT
        // from a non-existent help_topics table on subsequent requests.
        $this->record = (string) $topic->getKey();

        $this->bootStartsHelpTours();
    }

    public function getRecord(): Model
    {
        if ($this->record instanceof Model) {
            return $this->record;
        }

        $resolved = static::getResource()::resolveRecordRouteBinding((string) $this->record);

        abort_unless($resolved instanceof Model, 404);

        return $resolved;
    }

    protected function resolveRecordPropertyFromLivewire(): void
    {
        // Virtual HelpTopic — restored via getRecord() / TourRegistry, not Eloquent.
    }

    public function getTitle(): string|Htmlable
    {
        return $this->tour()->label();
    }

    public function getHeading(): string|Htmlable
    {
        return $this->tour()->label();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $tour = $this->tour();
        $user = $this->helpUser();
        $availabilityPage = $user instanceof User ? $this->helpAvailabilityPageClass($tour) : null;
        $available = $user instanceof User && $tour->isAvailable($user, $availabilityPage);
        $finished = $user instanceof User && resolve(TourCompletions::class)->hasFinished($user, $tour->key());
        $navigator = resolve(TourNavigator::class);
        $recoveryUrl = $user instanceof User
            ? $navigator->recoveryUrl($tour, $user, $availabilityPage)
            : null;

        $actions = [];

        if (! $available && filled($recoveryUrl)) {
            $actions[] = Action::make('recovery')
                ->label($navigator->recoveryLabel($tour))
                ->color('gray')
                ->url($recoveryUrl);
        }

        $actions[] = Action::make('start')
            ->label($finished ? __('Replay') : __('Start'))
            ->icon($finished ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedPlayCircle)
            ->disabled(! $available)
            ->action(fn () => $this->startTour($tour->key()));

        if (! $finished) {
            $actions[] = Action::make('dismiss')
                ->label(__('Dismiss'))
                ->color('gray')
                ->action(fn () => $this->dismissTour($tour->key()));
        }

        return $actions;
    }

    /**
     * @return array<string, mixed>
     */
    protected function tourViewData(): array
    {
        $tour = $this->tour();
        $user = $this->helpUser();
        $navigator = resolve(TourNavigator::class);

        if (! $user instanceof User) {
            return [
                'label' => $tour->label(),
                'available' => false,
                'finished' => false,
                'unavailableHint' => null,
                'recoveryUrl' => null,
                'recoveryLabel' => __('Open page'),
            ];
        }

        $pageClass = $this->helpAvailabilityPageClass($tour);
        $row = resolve(HelpCatalogue::class)->tourRow($tour, $user, $pageClass);

        return [
            ...$row,
            'finished' => resolve(TourCompletions::class)->hasFinished($user, $tour->key()),
            'openUrl' => $navigator->tourUrl($tour, $user, $pageClass),
        ];
    }

    private function tour(): Tour
    {
        $tour = resolve(TourRegistry::class)->find((string) $this->getRecord()->getKey());

        if (! $tour instanceof Tour) {
            abort(404);
        }

        return $tour;
    }
}
