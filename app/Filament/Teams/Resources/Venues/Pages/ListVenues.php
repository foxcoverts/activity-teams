<?php

declare(strict_types=1);

namespace App\Filament\Teams\Resources\Venues\Pages;

use App\Filament\Teams\Resources\Venues\Actions\GiveVenueAction;
use App\Filament\Teams\Resources\Venues\VenueResource;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVenues extends ListRecords
{
    protected static string $resource = VenueResource::class;

    /**
     * @return Action[]
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->extraAttributes(TourTarget::attributes('teams.venues.create')),
            GiveVenueAction::make(),
        ];
    }
}
