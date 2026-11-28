<?php

declare(strict_types=1);

namespace App\Filament\Teams\Resources\MerchandiseHistories\Pages;

use App\Filament\Teams\Resources\MerchandiseHistories\MerchandiseHistoryResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMerchandiseHistory extends ViewRecord
{
    protected static string $resource = MerchandiseHistoryResource::class;

    /**
     * @return EditAction[]
     */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
