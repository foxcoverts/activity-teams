<?php

declare(strict_types=1);

namespace App\Filament\Teams\Resources\MerchandiseOrders\Pages;

use App\Filament\Teams\Resources\MerchandiseOrders\MerchandiseOrderResource;
use App\Filament\Teams\Widgets\Manager\ShopAttentionWidget;
use Filament\Resources\Pages\ListRecords;

class ListMerchandiseOrders extends ListRecords
{
    protected static string $resource = MerchandiseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            ShopAttentionWidget::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
