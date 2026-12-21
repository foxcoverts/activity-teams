<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Audiences\Pages;

use App\Filament\Admin\Resources\Audiences\AudienceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAudience extends CreateRecord
{
    protected static string $resource = AudienceResource::class;
}
