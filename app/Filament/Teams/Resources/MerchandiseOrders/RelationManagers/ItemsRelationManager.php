<?php

namespace App\Filament\Teams\Resources\MerchandiseOrders\RelationManagers;

use App\Actions\AcceptMerchandiseOrderAction;
use App\Actions\AmendMerchandiseOrderLineAction;
use App\Actions\DeclineMerchandiseOrderAction;
use App\Actions\RemoveMerchandiseOrderLineAction;
use App\Actions\SetMerchandiseOrderDiscountAction;
use App\Actions\SetMerchandiseOrderLinePriceAction;
use App\Enums\MerchandiseLineIssue;
use App\Enums\MerchandiseOrderLineFulfilmentStatus;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Support\MerchandiseLineEditSchema;
use App\Filament\Support\MerchandiseMoneyInput;
use App\Filament\Support\SubmitsOnModEnter;
use App\Filament\Teams\Resources\MerchandiseShops\MerchandiseShopResource;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseLineAvailability;
use App\Support\MerchandiseVat;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Items';

    protected static ?string $modelLabel = 'item';

    protected static ?string $pluralModelLabel = 'items';

    protected static bool $shouldSkipAuthorization = true;

    protected static ?bool $isLazyLoaded = false;

    public function isReadOnly(): bool
    {
        return ! $this->canManageDiscounts() && ! $this->canAmendLines();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query
                ->with(['item.images', 'variant', 'backorder', 'order'])
                ->orderBy('sort'))
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->square()
                    ->imageSize(48)
                    ->grow(false)
                    ->getStateUsing(fn (MerchandiseOrderLine $record): ?string => $record->item?->thumbnailImage()?->thumbnailUrl())
                    ->alt(fn (MerchandiseOrderLine $record): string => $record->item_title)
                    ->url(fn (MerchandiseOrderLine $record): ?string => $this->productUrl($record)),
                TextColumn::make('item_title')
                    ->label(__('Item'))
                    ->url(fn (MerchandiseOrderLine $record): ?string => $this->productUrl($record))
                    ->description(function (MerchandiseOrderLine $record): ?string {
                        $parts = array_map(
                            fn (array $row): string => $row['label'].': '.$row['value'],
                            $record->personalisationSnapshot(),
                        );

                        $order = $this->getOwnerRecord();

                        if ($order instanceof MerchandiseOrder
                            && $order->status === MerchandiseOrderStatus::Submitted
                        ) {
                            $issue = MerchandiseLineAvailability::forOrderLine($record);

                            if ($issue instanceof MerchandiseLineIssue) {
                                array_unshift($parts, $issue->getLabel());
                            }
                        }

                        return $parts === [] ? null : implode(' · ', $parts);
                    }),
                TextColumn::make('variant_label')
                    ->label(__('Variant'))
                    ->placeholder('—'),
                TextColumn::make('unit_price')
                    ->label(__('Price'))
                    ->alignEnd()
                    ->html()
                    ->state(fn (MerchandiseOrderLine $record): HtmlString => $this->priceHtml(
                        $record->acceptedUnitPrice(),
                        $record->listUnitPrice(),
                        $record->hasUnitDiscount(),
                    )),
                TextColumn::make('quantity')
                    ->label(__('Qty'))
                    ->alignEnd(),
                TextColumn::make('fulfilment_status')
                    ->label(__('Status'))
                    ->badge(fn (): bool => $this->orderIsAccepted())
                    ->state(fn (MerchandiseOrderLine $record): ?MerchandiseOrderLineFulfilmentStatus => $this->orderIsAccepted()
                        ? $record->fulfilmentStatus()
                        : null)
                    ->url(fn (MerchandiseOrderLine $record): ?string => $this->orderIsAccepted()
                        ? $this->fulfilmentStatusUrlFor($record)
                        : null)
                    ->summarize([
                        Summarizer::make('subtotal')
                            ->hiddenLabel()
                            ->visible(fn (): bool => $this->hasOrderDiscount())
                            ->using(fn (): string => __('Subtotal'))
                            ->extraAttributes(['class' => 'fi-order-summary-label']),
                        Summarizer::make('vat')
                            ->hiddenLabel()
                            ->visible(fn (): bool => $this->includedVat() > 0)
                            ->using(fn (): string => MerchandiseVat::includedRowLabel())
                            ->extraAttributes(['class' => 'fi-order-summary-label']),
                        Summarizer::make('order_discount')
                            ->hiddenLabel()
                            ->visible(fn (): bool => $this->hasOrderDiscount())
                            ->using(fn (): string => __('Order discount'))
                            ->extraAttributes(['class' => 'fi-order-summary-label']),
                        Summarizer::make('total_due')
                            ->hiddenLabel()
                            ->using(fn (): string => __('Total due'))
                            ->extraAttributes(['class' => 'fi-order-summary-label']),
                    ]),
                TextColumn::make('line_total')
                    ->label(__('Total'))
                    ->alignEnd()
                    ->html()
                    ->state(fn (MerchandiseOrderLine $record): HtmlString => $this->priceHtml(
                        $record->lineTotal(),
                        $record->listLineTotal(),
                        $record->hasUnitDiscount(),
                    ))
                    ->summarize([
                        Summarizer::make('subtotal')
                            ->hiddenLabel()
                            ->visible(fn (): bool => $this->hasOrderDiscount())
                            ->using(fn (Builder $query): float => (float) $query->sum(DB::raw(
                                'COALESCE(accepted_unit_price, unit_price) * quantity',
                            )))
                            ->money('GBP', locale: 'en_GB'),
                        Summarizer::make('vat')
                            ->hiddenLabel()
                            ->visible(fn (): bool => $this->includedVat() > 0)
                            ->using(fn (): float => $this->includedVat())
                            ->money('GBP', locale: 'en_GB'),
                        Summarizer::make('order_discount')
                            ->hiddenLabel()
                            ->visible(fn (): bool => $this->hasOrderDiscount())
                            ->using(function (): float {
                                $order = $this->getOwnerRecord();

                                return $order instanceof MerchandiseOrder
                                    ? (float) $order->order_discount
                                    : 0.0;
                            })
                            ->money('GBP', locale: 'en_GB'),
                        Summarizer::make('total_due')
                            ->hiddenLabel()
                            ->using(function (): float {
                                $order = $this->getOwnerRecord();

                                if (! $order instanceof MerchandiseOrder) {
                                    return 0.0;
                                }

                                return $order->loadMissing('lines')->total();
                            })
                            ->money('GBP', locale: 'en_GB'),
                    ]),
            ])
            ->paginated(false)
            ->headerActions([
                $this->orderDiscountAction(),
                $this->acceptAction(),
                $this->declineAction(),
            ])
            ->recordActions([
                $this->editLineAction(),
                $this->removeLineAction(),
                $this->discountLineAction(),
            ])
            ->toolbarActions([])
            ->emptyStateHeading(__('No items on this order.'));
    }

    public function editLineAction(): Action
    {
        return Action::make('edit')
            ->label(__('Edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(__('Edit item'))
            ->modalIcon(Heroicon::OutlinedPencilSquare)
            ->visible(function (MerchandiseOrderLine $record): bool {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                if (! $order instanceof MerchandiseOrder
                    || ! $user instanceof User
                    || ! $user->can('amendLine', $order)
                    || ! $record->canBeAmended()
                ) {
                    return false;
                }

                // Qty-only member edit on Accepted cannot increase, so qty 1 is Remove-only.
                $memberSafeOnly = ! $user->manages($order->team)
                    && $order->status === MerchandiseOrderStatus::Accepted;

                return ! $memberSafeOnly || (int) $record->quantity > 1;
            })
            ->fillForm(fn (MerchandiseOrderLine $record): array => MerchandiseLineEditSchema::fillFromOrderLine($record))
            ->schema(function (MerchandiseOrderLine $record): array {
                $order = $this->getOwnerRecord();
                $user = auth()->user();
                $record->loadMissing('item');

                if (! $order instanceof MerchandiseOrder || ! $user instanceof User || $record->item === null) {
                    return [
                        TextInput::make('quantity')
                            ->label(__('Quantity'))
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue((int) $record->quantity),
                    ];
                }

                $isManager = $user->manages($order->team);
                $memberSafeOnly = ! $isManager
                    && $order->status === MerchandiseOrderStatus::Accepted;

                if ($memberSafeOnly) {
                    return MerchandiseLineEditSchema::components(
                        $record->item,
                        (string) $record->merchandise_item_variant_id,
                        includePersonalisation: false,
                        quantityOnly: true,
                        maxQuantity: (int) $record->quantity,
                    );
                }

                return MerchandiseLineEditSchema::components(
                    $record->item,
                    (string) $record->merchandise_item_variant_id,
                );
            })
            ->action(function (MerchandiseOrderLine $record, array $data): void {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                if (! $order instanceof MerchandiseOrder || ! $user instanceof User) {
                    return;
                }

                $isManager = $user->manages($order->team);
                $memberSafeOnly = ! $isManager
                    && $order->status === MerchandiseOrderStatus::Accepted;

                try {
                    $record->loadMissing('item');

                    $variantId = null;

                    if (! $memberSafeOnly && $record->item !== null) {
                        $variantId = MerchandiseLineEditSchema::resolvedVariantId(
                            $record->item,
                            $data,
                            (string) $record->merchandise_item_variant_id,
                        );
                    }

                    $result = resolve(AmendMerchandiseOrderLineAction::class)(
                        $record,
                        $user,
                        (int) $data['quantity'],
                        $variantId,
                        $memberSafeOnly
                            ? null
                            : MerchandiseLineEditSchema::personalisationAnswers($data),
                        memberSafeReduceOnly: $memberSafeOnly,
                    );
                } catch (ValidationException $validationException) {
                    Notification::make()
                        ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not update item.'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(__('Item updated'))
                    ->success()
                    ->send();

                if ($result['amount_due_changed'] && $order->fresh()->isUnpaid()) {
                    Notification::make()
                        ->title(__('Amount due changed'))
                        ->body(__('The member changed their order, so the amount due is now different. Send an updated payment request when you are ready.'))
                        ->warning()
                        ->send();
                }

                $this->refreshOrderTotals();
            });
    }

    public function removeLineAction(): Action
    {
        return Action::make('remove')
            ->label(__('Remove'))
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->tooltip(__('Remove'))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Remove item'))
            ->modalDescription(__('Remove this item from the order?'))
            ->modalSubmitActionLabel(__('Remove'))
            ->visible(function (MerchandiseOrderLine $record): bool {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                return $order instanceof MerchandiseOrder
                    && $user instanceof User
                    && $user->can('amendLine', $order)
                    && $record->canBeAmended();
            })
            ->action(function (MerchandiseOrderLine $record): void {
                $user = auth()->user();

                if (! $user instanceof User) {
                    return;
                }

                try {
                    $result = resolve(RemoveMerchandiseOrderLineAction::class)($record, $user);
                } catch (ValidationException $validationException) {
                    Notification::make()
                        ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not remove item.'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title($result['order_cancelled'] ? __('Order cancelled') : __('Removed'))
                    ->success()
                    ->send();

                if ($result['amount_due_changed'] && ! $result['order_cancelled']) {
                    Notification::make()
                        ->title(__('Amount due changed'))
                        ->body(__('The member changed their order, so the amount due is now different. Send an updated payment request when you are ready.'))
                        ->warning()
                        ->send();
                }

                $this->refreshOrderTotals();
            });
    }

    public function discountLineAction(): Action
    {
        return Action::make('discountLine')
            ->label(__('Adjust price'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->iconButton()
            ->tooltip(__('Adjust price'))
            ->modalHeading(__('Adjust price'))
            ->modalIcon(Heroicon::OutlinedBanknotes)
            ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.adjust-price'))
            ->extraModalWindowAttributes(TourTarget::attributes('teams.merchandise.orders.adjust-price-form'))
            ->visible(fn (): bool => $this->canManageDiscounts())
            ->fillForm(function (MerchandiseOrderLine $record): array {
                $accepted = $record->acceptedUnitPrice();
                $list = $record->listUnitPrice();

                return [
                    'accepted_unit_price' => number_format($accepted, 2, '.', ''),
                    'discount' => number_format(max(0, $list - $accepted), 2, '.', ''),
                ];
            })
            ->schema(fn (MerchandiseOrderLine $record): array => [
                MerchandiseMoneyInput::make('accepted_unit_price')
                    ->label(__('Price'))
                    ->required()
                    ->rules([
                        'numeric',
                        'min:0',
                        'decimal:0,2',
                        'lte:'.$record->listUnitPrice(),
                    ])
                    ->afterStateUpdated(function (TextInput $component, Set $set, mixed $state) use ($record): void {
                        $formatted = MerchandiseMoneyInput::formatState($state);

                        if ($formatted !== null && (string) $state !== $formatted) {
                            $component->state($formatted);
                        }

                        $accepted = is_numeric($formatted ?? $state) ? (float) ($formatted ?? $state) : 0.0;
                        $set('discount', MerchandiseMoneyInput::formatState(
                            max(0, round($record->listUnitPrice() - $accepted, 2)),
                        ));
                    })
                    ->helperText(__('List price :amount', [
                        'amount' => MerchandiseVat::formatCurrency($record->listUnitPrice()),
                    ])),
                MerchandiseMoneyInput::make('discount')
                    ->label(__('Discount'))
                    ->required()
                    ->rules([
                        'numeric',
                        'min:0',
                        'decimal:0,2',
                        'lte:'.$record->listUnitPrice(),
                    ])
                    ->afterStateUpdated(function (TextInput $component, Set $set, mixed $state) use ($record): void {
                        $formatted = MerchandiseMoneyInput::formatState($state);

                        if ($formatted !== null && (string) $state !== $formatted) {
                            $component->state($formatted);
                        }

                        $discount = is_numeric($formatted ?? $state) ? (float) ($formatted ?? $state) : 0.0;
                        $set('accepted_unit_price', MerchandiseMoneyInput::formatState(
                            max(0, round($record->listUnitPrice() - $discount, 2)),
                        ));
                    }),
            ])
            ->action(function (MerchandiseOrderLine $record, array $data): void {
                $user = auth()->user();

                if (! $user instanceof User) {
                    return;
                }

                resolve(SetMerchandiseOrderLinePriceAction::class)(
                    $record,
                    $user,
                    $data['accepted_unit_price'] ?? $record->listUnitPrice(),
                );

                $this->refreshOrderTotals();
            });
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        if (! $ownerRecord instanceof MerchandiseOrder) {
            return null;
        }

        $count = $ownerRecord->lines()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function orderDiscountAction(): Action
    {
        return Action::make('orderDiscount')
            ->label(__('Order discount'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(__('Order discount'))
            ->modalIcon(Heroicon::OutlinedBanknotes)
            ->modalDescription(__('Take a value off the whole order when the credit does not belong to a single line.'))
            ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.order-discount'))
            ->extraModalWindowAttributes(TourTarget::attributes('teams.merchandise.orders.order-discount-form'))
            ->visible(fn (): bool => $this->canManageDiscounts())
            ->fillForm(function (): array {
                $order = $this->getOwnerRecord();

                return [
                    'order_discount' => $order instanceof MerchandiseOrder
                        ? number_format((float) $order->order_discount, 2, '.', '')
                        : '0.00',
                ];
            })
            ->schema([
                MerchandiseMoneyInput::make('order_discount')
                    ->label(__('Order discount'))
                    ->required()
                    ->rules(['numeric', 'min:0', 'decimal:0,2'])
                    ->helperText(function (): ?string {
                        $order = $this->getOwnerRecord();

                        if (! $order instanceof MerchandiseOrder) {
                            return null;
                        }

                        $order->loadMissing('lines');

                        return __('Items subtotal :amount', [
                            'amount' => MerchandiseVat::formatCurrency($order->itemsSubtotal()),
                        ]);
                    }),
            ])
            ->action(function (array $data): void {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                if (! $order instanceof MerchandiseOrder || ! $user instanceof User) {
                    return;
                }

                resolve(SetMerchandiseOrderDiscountAction::class)(
                    $order,
                    $user,
                    $data['order_discount'] ?? 0,
                );

                $this->refreshOrderTotals();
            });
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')
            ->label(__('Accept'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color(Palette::positive())
            ->modalHeading(__('Accept order'))
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.accept'))
            ->extraModalWindowAttributes(TourTarget::attributes('teams.merchandise.orders.accept-form'))
            ->modalDescription(function (): ?string {
                $order = $this->getOwnerRecord();

                if (! $order instanceof MerchandiseOrder) {
                    return null;
                }

                $order->loadMissing(['lines', 'team']);

                return __('Total due :amount. Discounts already set on the items stay as they are.', [
                    'amount' => MerchandiseVat::formatCurrency($order->total()),
                ]);
            })
            ->fillForm(function (): array {
                $order = $this->getOwnerRecord();

                if (! $order instanceof MerchandiseOrder) {
                    return [];
                }

                $order->loadMissing('team');

                return [
                    'treasurer_email' => $order->team?->treasurer_email,
                ];
            })
            ->schema(function (): array {
                $order = $this->getOwnerRecord();
                $due = $order instanceof MerchandiseOrder
                    ? $order->loadMissing('lines')->total()
                    : 0.0;

                $fields = [];

                if ($due > 0) {
                    $fields[] = TextInput::make('treasurer_email')
                        ->label(__('Treasurer email'))
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->helperText(__('Asks the treasurer to arrange payment with the member. The member and you are copied.'));
                }

                $fields[] = Textarea::make('acceptance_note')
                    ->label(__('Note'))
                    ->rows(3)
                    ->maxLength(2000)
                    ->helperText(__('Optional. Visible to managers on this order.'))
                    ->extraAlpineAttributes(SubmitsOnModEnter::attributes());

                return $fields;
            })
            ->visible(function (): bool {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                return $order instanceof MerchandiseOrder
                    && $user instanceof User
                    && $user->can('accept', $order);
            })
            ->action(function (array $data): void {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                if (! $order instanceof MerchandiseOrder || ! $user instanceof User) {
                    return;
                }

                try {
                    resolve(AcceptMerchandiseOrderAction::class)(
                        $order,
                        $user,
                        $data['acceptance_note'] ?? null,
                        $data['treasurer_email'] ?? null,
                    );
                } catch (ValidationException $validationException) {
                    Notification::make()
                        ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not accept order.'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(__('Order accepted'))
                    ->success()
                    ->send();

                $this->refreshOrderTotals();
            });
    }

    public function declineAction(): Action
    {
        return Action::make('decline')
            ->label(__('Decline'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color(Palette::destructive())
            ->modalHeading(__('Decline order'))
            ->modalIcon(Heroicon::OutlinedNoSymbol)
            ->modalDescription(__('Explain what needs to change. The member can reopen into their basket later to update and submit again.'))
            ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.decline'))
            ->extraModalWindowAttributes(TourTarget::attributes('teams.merchandise.orders.decline-form'))
            ->schema([
                Textarea::make('decline_reason')
                    ->label(__('Reason'))
                    ->rows(4)
                    ->required()
                    ->minLength(3)
                    ->maxLength(2000)
                    ->extraAlpineAttributes(SubmitsOnModEnter::attributes()),
            ])
            ->visible(function (): bool {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                return $order instanceof MerchandiseOrder
                    && $user instanceof User
                    && $user->can('decline', $order);
            })
            ->action(function (array $data): void {
                $order = $this->getOwnerRecord();
                $user = auth()->user();

                if (! $order instanceof MerchandiseOrder || ! $user instanceof User) {
                    return;
                }

                try {
                    resolve(DeclineMerchandiseOrderAction::class)(
                        $order,
                        $user,
                        (string) ($data['decline_reason'] ?? ''),
                    );
                } catch (ValidationException $validationException) {
                    Notification::make()
                        ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not decline order.'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(__('Order declined'))
                    ->success()
                    ->send();

                $this->refreshOrderTotals();
            });
    }

    protected function refreshOrderTotals(): void
    {
        $this->getOwnerRecord()->refresh()->unsetRelation('lines');
        $this->resetTable();
        $this->dispatch('merchandise-order-totals-updated');
    }

    protected function canManageDiscounts(): bool
    {
        $order = $this->getOwnerRecord();
        $user = auth()->user();

        return $order instanceof MerchandiseOrder
            && $user instanceof User
            && $user->can('discount', $order);
    }

    protected function canAmendLines(): bool
    {
        $order = $this->getOwnerRecord();
        $user = auth()->user();

        return $order instanceof MerchandiseOrder
            && $user instanceof User
            && $user->can('amendLine', $order);
    }

    protected function orderIsAccepted(): bool
    {
        $order = $this->getOwnerRecord();

        return $order instanceof MerchandiseOrder
            && $order->status === MerchandiseOrderStatus::Accepted;
    }

    protected function hasOrderDiscount(): bool
    {
        $order = $this->getOwnerRecord();

        return $order instanceof MerchandiseOrder
            && (float) $order->order_discount > 0;
    }

    protected function includedVat(): float
    {
        $order = $this->getOwnerRecord();

        return $order instanceof MerchandiseOrder
            ? $order->loadMissing('lines')->vatTotal()
            : 0.0;
    }

    private function priceHtml(float $accepted, float $list, bool $discounted): HtmlString
    {
        $acceptedLabel = MerchandiseVat::formatCurrency($accepted);

        if (! $discounted) {
            return new HtmlString(e($acceptedLabel));
        }

        $listLabel = MerchandiseVat::formatCurrency($list);
        $offLabel = MerchandiseVat::formatCurrency(max(0, round($list - $accepted, 2)));

        return new HtmlString(
            '<span class="inline-flex flex-col items-end gap-0.5">'
            .'<span class="font-semibold text-gray-950 dark:text-white">'.e($acceptedLabel).'</span>'
            .'<span class="text-xs font-medium text-danger-600 dark:text-danger-400">−'.e($offLabel).'</span>'
            .'<span class="text-xs text-gray-500 line-through dark:text-gray-400">'.e($listLabel).'</span>'
            .'</span>'
        );
    }

    private function fulfilmentStatusUrlFor(MerchandiseOrderLine $record): ?string
    {
        $user = auth()->user();
        $team = Filament::getTenant();

        if (! $user instanceof User || ! $team instanceof Team || ! $user->manages($team)) {
            return null;
        }

        return $record->fulfilmentStatusUrl();
    }

    private function productUrl(MerchandiseOrderLine $record): ?string
    {
        if ($record->item === null) {
            return null;
        }

        return MerchandiseShopResource::getUrl('view', ['record' => $record->item]);
    }
}
