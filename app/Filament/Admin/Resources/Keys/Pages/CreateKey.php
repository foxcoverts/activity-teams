<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Keys\Pages;

use App\Filament\Admin\Resources\Keys\KeyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateKey extends CreateRecord
{
    protected static string $resource = KeyResource::class;
}
