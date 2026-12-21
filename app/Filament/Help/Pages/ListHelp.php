<?php

namespace App\Filament\Help\Pages;

use App\Filament\Help\Concerns\StartsHelpTours;
use App\Filament\Help\HelpResource;
use App\Models\User;
use App\Tours\HelpCatalogue;
use App\Tours\TourNavigator;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ListHelp extends Page
{
    use StartsHelpTours;

    protected static string $resource = HelpResource::class;

    protected static ?string $title = null;

    protected string $view = 'filament.help.list-help';

    public function mount(): void
    {
        $this->bootStartsHelpTours();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Help');
    }

    public function getHeading(): string|Htmlable
    {
        return __('Help');
    }

    public function getBreadcrumb(): ?string
    {
        return static::$breadcrumb ?? __('filament-panels::resources/pages/list-records.breadcrumb');
    }

    public static function getNavigationIcon(): string|\BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedQuestionMarkCircle;
    }

    /**
     * @return array<string, mixed>
     */
    protected function helpViewData(): array
    {
        $user = $this->helpUser();
        $pageClass = resolve(TourNavigator::class)->contextPageClassFromReferer();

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
}
