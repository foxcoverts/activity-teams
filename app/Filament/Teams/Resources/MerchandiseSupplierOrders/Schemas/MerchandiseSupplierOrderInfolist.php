<?php

namespace App\Filament\Teams\Resources\MerchandiseSupplierOrders\Schemas;

use App\Filament\Teams\Resources\MerchandiseSupplierOrders\Pages\ViewMerchandiseSupplierOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\MerchandiseSupplierOrder;
use App\Support\MerchandiseSupplierOrderExporter;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;

class MerchandiseSupplierOrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Supplier order'))
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('supplier.name')
                            ->label(__('Supplier')),
                        TextEntry::make('sent_at')
                            ->label(__('Sent'))
                            ->dateTime('j M Y H:i')
                            ->placeholder(__('Draft')),
                        TextEntry::make('notes')
                            ->label(__('Notes'))
                            ->placeholder('-')
                            ->prose()
                            ->visible(fn (MerchandiseSupplierOrder $record): bool => filled($record->notes)),
                    ]),
                Section::make(__('Lines'))
                    ->icon(Heroicon::OutlinedTableCells)
                    ->columns(1)
                    ->columnSpanFull()
                    ->extraAttributes([
                        'class' => 'flush-table-panel',
                    ])
                    ->footerActions([
                        Action::make('markAllArrived')
                            ->label(function (MerchandiseSupplierOrder $record): string {
                                $record->loadMissing('lines');

                                $allArrived = $record->lines->isNotEmpty()
                                    && $record->lines->every(
                                        fn (MerchandiseOrderLine $line): bool => $line->isArrived(),
                                    );

                                return $allArrived
                                    ? __('Clear arrived')
                                    : __('Mark all arrived');
                            })
                            ->color('gray')
                            ->outlined()
                            ->size(Size::Small)
                            ->visible(fn (MerchandiseSupplierOrder $record): bool => $record->isSent()
                                && $record->lines()->exists())
                            ->action(function (ViewMerchandiseSupplierOrder $livewire): void {
                                $livewire->toggleArrivedSelectAll();
                            }),
                    ])
                    ->schema([
                        ViewEntry::make('export_table')
                            ->hiddenLabel()
                            ->view('filament.teams.resources.merchandise-supplier-orders.export-table')
                            ->viewData(function (MerchandiseSupplierOrder $record): array {
                                $record->load([
                                    'lines.order.user',
                                    'lines.variant.optionValues.axis',
                                    'lines.item.optionAxes',
                                ]);

                                $goodsIn = $record->isSent();
                                $selectedLineIds = $goodsIn
                                    ? $record->lines
                                        ->filter(fn ($line): bool => $line->isArrived())
                                        ->modelKeys()
                                    : $record->lines->modelKeys();

                                return [
                                    'table' => app(MerchandiseSupplierOrderExporter::class)->board(
                                        lines: $record->lines,
                                        selectedLineIds: $selectedLineIds,
                                        editable: $goodsIn,
                                        showOnHandHint: false,
                                        goodsIn: $goodsIn,
                                    ),
                                ];
                            }),
                    ]),
            ]);
    }
}
