<?php

namespace App\Filament\Teams\Resources\MerchandiseBasketLines\Tables;

use App\Filament\Support\RefreshesNavigationChrome;
use App\Filament\Teams\Resources\MerchandiseShops\MerchandiseShopResource;
use App\Models\MerchandiseBasketLine;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseVat;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Livewire\Component;

class MerchandiseBasketLinesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->square()
                    ->imageSize(48)
                    ->grow(false)
                    ->getStateUsing(fn (MerchandiseBasketLine $record): ?string => $record->item?->thumbnailImage()?->thumbnailUrl())
                    ->alt(fn (MerchandiseBasketLine $record): ?string => $record->item?->title)
                    ->url(fn (MerchandiseBasketLine $record): ?string => static::productUrl($record)),
                TextColumn::make('item.title')
                    ->label(__('Item'))
                    ->url(fn (MerchandiseBasketLine $record): ?string => static::productUrl($record))
                    ->description(function (MerchandiseBasketLine $record): ?string {
                        $parts = collect($record->personalisationSnapshot())
                            ->map(fn (array $row): string => $row['label'].': '.$row['value']);

                        return $parts->isEmpty() ? null : $parts->implode(' · ');
                    }),
                TextColumn::make('variant.label')
                    ->label(__('Variant')),
                TextColumn::make('unit_price')
                    ->label(__('Price'))
                    ->alignEnd()
                    ->state(fn (MerchandiseBasketLine $record): float => $record->unitPrice())
                    ->money('GBP'),
                TextInputColumn::make('quantity')
                    ->label(__('Qty'))
                    ->type('number')
                    ->rules(['required', 'integer', 'min:0'])
                    ->grow(false)
                    ->extraAttributes(['class' => 'basket-qty-input'])
                    ->updateStateUsing(function (MerchandiseBasketLine $record, mixed $state): mixed {
                        $quantity = (int) $state;

                        if ($quantity < 1) {
                            $record->delete();

                            return 0;
                        }

                        $record->update(['quantity' => $quantity]);

                        return $quantity;
                    })
                    ->afterStateUpdated(function (?Component $livewire, mixed $state): void {
                        RefreshesNavigationChrome::dispatch($livewire);

                        // Only rebuild when the line is gone — a full reset steals focus from qty.
                        if ((int) $state >= 1 || $livewire === null || ! method_exists($livewire, 'resetTable')) {
                            return;
                        }

                        $livewire->resetTable();
                    }),
                IconColumn::make('remove')
                    ->label('')
                    ->state(true)
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->tooltip(__('Remove'))
                    ->alignCenter()
                    ->grow(false)
                    ->width('1%')
                    ->action(
                        DeleteAction::make('remove')
                            ->label(__('Remove'))
                            ->modalHeading(__('Remove item'))
                            ->modalDescription(__('Remove this item from your basket?'))
                            ->modalSubmitActionLabel(__('Remove'))
                            ->successNotificationTitle(__('Removed'))
                            ->after(function (?Component $livewire): void {
                                RefreshesNavigationChrome::dispatch($livewire);
                            }),
                    ),
                TextColumn::make('line_total')
                    ->label(__('Line total'))
                    ->state(fn (MerchandiseBasketLine $record): float => $record->lineTotal())
                    ->money('GBP')
                    ->alignEnd()
                    ->summarize([
                        Summarizer::make('vat')
                            ->label(fn (): string => MerchandiseVat::includedRowLabel())
                            ->visible(fn (): bool => static::currentBasketHasVat())
                            ->using(fn (Builder $query): float => static::basketVatTotal($query))
                            ->money('GBP', locale: 'en_GB'),
                        Summarizer::make('total')
                            ->label(__('Total'))
                            ->using(fn (Builder $query): float => static::basketSubtotal($query))
                            ->money('GBP', locale: 'en_GB'),
                    ]),
            ])
            ->paginated(false)
            ->emptyStateHeading(__('Your basket is empty'))
            ->emptyStateDescription(__('Browse the shop and add items to get started.'));
    }

    private static function basketLines(Builder $query): Collection
    {
        $ids = (clone $query)->pluck('id');

        return MerchandiseBasketLine::query()
            ->whereKey($ids)
            ->with(['variant', 'item'])
            ->get();
    }

    private static function basketSubtotal(Builder $query): float
    {
        return round(
            (float) static::basketLines($query)->sum(
                fn (MerchandiseBasketLine $line): float => $line->lineTotal(),
            ),
            2,
        );
    }

    private static function basketVatTotal(Builder $query): float
    {
        return round(
            (float) static::basketLines($query)->sum(
                fn (MerchandiseBasketLine $line): float => $line->vatAmount(),
            ),
            2,
        );
    }

    private static function currentBasketHasVat(): bool
    {
        $team = Filament::getTenant();
        $user = auth()->user();

        if (! $team instanceof Team || ! $user instanceof User) {
            return false;
        }

        return MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->with('item')
            ->get()
            ->contains(fn (MerchandiseBasketLine $line): bool => $line->vatTreatment()->includesVat());
    }

    private static function productUrl(MerchandiseBasketLine $record): ?string
    {
        if ($record->item === null) {
            return null;
        }

        return MerchandiseShopResource::getUrl('view', ['record' => $record->item]);
    }
}
