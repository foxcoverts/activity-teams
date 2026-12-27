<?php

namespace App\Filament\Teams\Resources\MerchandiseBasketLines\Tables;

use App\Actions\AmendMerchandiseBasketLineAction;
use App\Actions\SyncMerchandiseBasketReopenStateAction;
use App\Enums\MerchandiseLineIssue;
use App\Filament\Support\MerchandiseLineEditSchema;
use App\Filament\Support\RefreshesNavigationChrome;
use App\Filament\Teams\Resources\MerchandiseShops\MerchandiseShopResource;
use App\Models\MerchandiseBasketLine;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseVat;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class MerchandiseBasketLinesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->extraAttributes(TourTarget::attributes('teams.shop.basket-lines'))
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->square()
                    ->imageSize(48)
                    ->grow(false)
                    ->getStateUsing(fn (MerchandiseBasketLine $record): ?string => $record->item?->thumbnailImage()?->thumbnailUrl())
                    ->alt(fn (MerchandiseBasketLine $record): string => $record->displayTitle()),
                TextColumn::make('item.title')
                    ->label(__('Item'))
                    ->state(fn (MerchandiseBasketLine $record): string => $record->displayTitle())
                    ->url(fn (MerchandiseBasketLine $record): ?string => $record->item !== null
                        ? MerchandiseShopResource::getUrl('view', ['record' => $record->item])
                        : null)
                    ->description(function (MerchandiseBasketLine $record): ?string {
                        $issue = $record->issue();
                        $parts = array_map(
                            fn (array $row): string => $row['label'].': '.$row['value'],
                            $record->personalisationSnapshot(),
                        );

                        if ($issue instanceof MerchandiseLineIssue) {
                            array_unshift($parts, $issue->getLabel());
                        }

                        return $parts === [] ? null : implode(' · ', $parts);
                    })
                    ->color(fn (MerchandiseBasketLine $record): ?array => $record->issue() instanceof MerchandiseLineIssue
                        ? Palette::uncertain()
                        : null),
                TextColumn::make('variant.label')
                    ->label(__('Variant'))
                    ->state(fn (MerchandiseBasketLine $record): string => $record->displayVariantLabel()),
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
                    ->disabled(fn (MerchandiseBasketLine $record): bool => $record->issue() === MerchandiseLineIssue::Ghost)
                    ->extraAttributes(['class' => 'basket-qty-input'])
                    ->updateStateUsing(function (MerchandiseBasketLine $record, mixed $state): mixed {
                        $quantity = (int) $state;

                        if ($quantity < 1) {
                            $record->delete();
                            self::syncReopenAfterBasketChange();

                            return 0;
                        }

                        $record->update(['quantity' => $quantity]);

                        return $quantity;
                    })
                    ->afterStateUpdated(function (?Component $livewire, mixed $state): void {
                        RefreshesNavigationChrome::dispatch($livewire);

                        if ((int) $state >= 1 || ! $livewire instanceof Component || ! method_exists($livewire, 'resetTable')) {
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
                                self::syncReopenAfterBasketChange();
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
                            ->visible(fn (): bool => self::currentBasketHasVat())
                            ->using(fn (Builder $query): float => self::basketVatTotal($query))
                            ->money('GBP', locale: 'en_GB'),
                        Summarizer::make('total')
                            ->label(__('Total'))
                            ->using(fn (Builder $query): float => self::basketSubtotal($query))
                            ->money('GBP', locale: 'en_GB'),
                    ]),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label(__('Edit'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading(__('Edit basket item'))
                    ->modalIcon(Heroicon::OutlinedPencilSquare)
                    ->fillForm(fn (MerchandiseBasketLine $record): array => MerchandiseLineEditSchema::fillFromBasketLine($record))
                    ->schema(function (MerchandiseBasketLine $record): array {
                        $record->loadMissing('item');

                        if ($record->item === null || $record->issue() === MerchandiseLineIssue::Ghost) {
                            return [];
                        }

                        return MerchandiseLineEditSchema::components(
                            $record->item,
                            (string) $record->merchandise_item_variant_id,
                        );
                    })
                    ->visible(fn (MerchandiseBasketLine $record): bool => $record->issue() !== MerchandiseLineIssue::Ghost
                        && $record->item !== null)
                    ->action(function (MerchandiseBasketLine $record, array $data): void {
                        $user = auth()->user();

                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            $record->loadMissing('item');

                            resolve(AmendMerchandiseBasketLineAction::class)(
                                $record,
                                $user,
                                (int) $data['quantity'],
                                $record->item !== null
                                    ? MerchandiseLineEditSchema::resolvedVariantId(
                                        $record->item,
                                        $data,
                                        (string) $record->merchandise_item_variant_id,
                                    )
                                    : null,
                                MerchandiseLineEditSchema::personalisationAnswers($data),
                            );
                        } catch (ValidationException $validationException) {
                            Notification::make()
                                ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not update item.'))
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->paginated(false)
            ->emptyStateHeading(__('Your basket is empty'))
            ->emptyStateDescription(__('Browse the shop and add items to get started.'));
    }

    private static function syncReopenAfterBasketChange(): void
    {
        $team = Filament::getTenant();
        $user = auth()->user();

        if (! $team instanceof Team || ! $user instanceof User) {
            return;
        }

        resolve(SyncMerchandiseBasketReopenStateAction::class)($team, $user);
    }

    /**
     * @return Collection<int, MerchandiseBasketLine>
     */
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
            (float) self::basketLines($query)->sum(
                fn (MerchandiseBasketLine $line): float => $line->lineTotal(),
            ),
            2,
        );
    }

    private static function basketVatTotal(Builder $query): float
    {
        return round(
            (float) self::basketLines($query)->sum(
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
}
