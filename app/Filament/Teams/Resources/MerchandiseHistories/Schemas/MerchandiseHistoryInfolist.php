<?php

declare(strict_types=1);

namespace App\Filament\Teams\Resources\MerchandiseHistories\Schemas;

use App\Filament\Support\Infolists\PersonEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class MerchandiseHistoryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('History entry'))
                    ->icon(Heroicon::OutlinedGift)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        PersonEntry::make('user.name')
                            ->label(__('Member'))
                            ->memberUrl(),
                        TextEntry::make('variant.item.title')
                            ->label(__('Item')),
                        TextEntry::make('variant.label')
                            ->label(__('Variant')),
                        TextEntry::make('quantity')
                            ->label(__('Quantity')),
                        TextEntry::make('issued_on')
                            ->label(__('Issued on'))
                            ->date(),
                        TextEntry::make('source')
                            ->label(__('Source'))
                            ->badge(),
                        TextEntry::make('note')
                            ->label(__('Note'))
                            ->placeholder('-')
                            ->prose(),
                    ]),
            ]);
    }
}
