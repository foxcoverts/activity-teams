<?php

namespace App\Filament\Teams\Resources\Bookings\Actions;

use Filament\Actions\CreateAction as BaseCreateAction;

class CreateAction
{
    public static function make(): BaseCreateAction
    {
        return BaseCreateAction::make()
            ->authorizationTooltip();
    }
}
