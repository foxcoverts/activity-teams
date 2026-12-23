<?php

declare(strict_types=1);

namespace App\Filament\Member\Resources\Keys\Pages;

use App\Filament\Keys\PassKeyAction;
use App\Filament\Keys\ReturnKeyToCupboardAction;
use App\Filament\Member\Resources\Keys\KeyResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewKey extends ViewRecord
{
    protected static string $resource = KeyResource::class;

    /**
     * @return Action[]
     */
    protected function getHeaderActions(): array
    {
        return [
            PassKeyAction::make(),
            ReturnKeyToCupboardAction::make(),
        ];
    }
}
