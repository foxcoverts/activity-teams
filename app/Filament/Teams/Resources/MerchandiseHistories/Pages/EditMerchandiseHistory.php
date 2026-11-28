<?php

namespace App\Filament\Teams\Resources\MerchandiseHistories\Pages;

use App\Filament\Teams\Resources\MerchandiseHistories\MerchandiseHistoryResource;
use App\Models\MerchandiseHistory;
use App\Models\MerchandiseItemVariant;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditMerchandiseHistory extends EditRecord
{
    protected static string $resource = MerchandiseHistoryResource::class;

    /**
     * @return Action[]
     */
    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $variantId = $data['merchandise_item_variant_id'] ?? null;

        if (filled($variantId)) {
            $data['merchandise_item_id'] = MerchandiseItemVariant::query()
                ->whereKey($variantId)
                ->value('merchandise_item_id');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();

        if ($record instanceof MerchandiseHistory) {
            $data['source'] = $record->source;
            $data['team_id'] = $record->team_id;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
