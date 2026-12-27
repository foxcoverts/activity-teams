<?php

declare(strict_types=1);

namespace App\Filament\Teams\Resources\MerchandiseItems\Pages;

use App\Filament\Teams\Resources\MerchandiseItems\MerchandiseItemResource;
use App\Tours\TourTarget;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMerchandiseItems extends ListRecords
{
    protected static string $resource = MerchandiseItemResource::class;

    /**
     * @return CreateAction[]
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->extraAttributes(TourTarget::attributes('teams.merchandise.items.new')),
        ];
    }
}
