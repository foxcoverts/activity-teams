<?php

declare(strict_types=1);

namespace App\Filament\Teams\Resources\Documents\Pages;

use App\Filament\Documents\DownloadDocumentAction;
use App\Filament\Teams\Resources\Documents\DocumentResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewDocument extends ViewRecord
{
    protected static string $resource = DocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            DownloadDocumentAction::make(),
        ];
    }
}
