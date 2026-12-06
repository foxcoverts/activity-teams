<?php

namespace App\Filament\Teams\Pages;

use App\Actions\HandOverMerchandiseOrderLineAction;
use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Resources\MerchandiseOrders\MerchandiseOrderResource;
use App\Models\MerchandiseOrderLine;
use App\Models\Team;
use App\Models\User;
use App\Support\Palette;
use App\Tours\TourTarget;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class MerchandisePicking extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Merchandise;

    protected static ?string $navigationParentItem = 'Orders';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Picking';

    protected static ?string $slug = 'picking';

    protected string $view = 'filament-panels::pages.page';

    public static function getNavigationLabel(): string
    {
        return __('Picking');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Picking');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $team = Filament::getTenant();

        return $user instanceof User
            && $team instanceof Team
            && $team->featureEnabled(TeamFeature::Shop)
            && $user->manages($team);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make()
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $team = $this->team();

        return $table
            ->query(
                MerchandiseOrderLine::query()
                    ->with(['order.user', 'variant', 'item'])
                    ->whereHas(
                        'order',
                        fn (Builder $orders): Builder => $orders
                            ->whereBelongsTo($team)
                            ->where('status', MerchandiseOrderStatus::Accepted),
                    )
                    ->readyToHandOver(),
            )
            ->defaultGroup(
                Group::make('order.user_id')
                    ->label(__('Member'))
                    ->titlePrefixedWithLabel(false)
                    ->getTitleFromRecordUsing(fn (MerchandiseOrderLine $record): string => $record->order?->user?->name ?? __('Unknown'))
                    ->collapsible()
                    ->orderQueryUsing(function (Builder $query, string $direction): Builder {
                        return $query
                            ->join('merchandise_orders', 'merchandise_orders.id', '=', 'merchandise_order_lines.merchandise_order_id')
                            ->join('users', 'users.id', '=', 'merchandise_orders.user_id')
                            ->orderBy('users.name', $direction)
                            ->orderBy('merchandise_order_lines.created_at')
                            ->select('merchandise_order_lines.*');
                    }),
            )
            ->groupingSettingsHidden()
            ->columns([
                TextColumn::make('item_title')
                    ->label(__('Item'))
                    ->description(function (MerchandiseOrderLine $record): ?string {
                        $parts = collect($record->personalisationSnapshot())
                            ->map(fn (array $row): string => $row['label'].': '.$row['value']);

                        return $parts->isEmpty() ? null : $parts->implode(' · ');
                    })
                    ->searchable(),
                TextColumn::make('variant_label')
                    ->label(__('Variant'))
                    ->placeholder('—'),
                TextColumn::make('qty')
                    ->label(__('Qty'))
                    ->alignEnd()
                    ->state(fn (MerchandiseOrderLine $record): string => $record->handed_over_quantity.' / '.$record->quantity),
                TextColumn::make('source')
                    ->label(__('Source'))
                    ->badge()
                    ->state(function (MerchandiseOrderLine $record): string {
                        if ($record->isArrived()) {
                            return __('Arrived');
                        }

                        return __('On hand (:count)', [
                            'count' => (int) ($record->variant?->stock_quantity ?? 0),
                        ]);
                    }),
            ])
            ->filters([
                SelectFilter::make('member')
                    ->label(__('Member'))
                    ->options(
                        fn (): array => $team->members()
                            ->orderBy('name')
                            ->get()
                            ->pluck('name', 'id')
                            ->all(),
                    )
                    ->searchable()
                    ->preload()
                    ->query(function (Builder $query, array $data): Builder {
                        $memberId = $data['value'] ?? null;

                        if (blank($memberId)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'order',
                            fn (Builder $orders): Builder => $orders->where('user_id', $memberId),
                        );
                    }),
            ])
            ->recordActions([
                Action::make('handOver')
                    ->label(__('Hand over'))
                    ->icon(Heroicon::OutlinedHandRaised)
                    ->modalHeading(__('Hand over'))
                    ->modalIcon(Heroicon::OutlinedHandRaised)
                    ->extraAttributes(TourTarget::attributes('teams.merchandise.picking.hand-over'))
                    ->visible(fn (MerchandiseOrderLine $record): bool => $this->maxHandoverQuantity($record) >= 1)
                    ->requiresConfirmation(fn (MerchandiseOrderLine $record): bool => $this->maxHandoverQuantity($record) === 1)
                    ->modalDescription(function (MerchandiseOrderLine $record): ?string {
                        if ($this->maxHandoverQuantity($record) !== 1) {
                            return null;
                        }

                        return $record->isCupboardHandoverPath()
                            ? __('Hand over this item from on-hand stock?')
                            : __('Hand over this arrived item?');
                    })
                    ->schema(function (MerchandiseOrderLine $record): array {
                        if ($this->maxHandoverQuantity($record) <= 1) {
                            return [];
                        }

                        return [
                            TextInput::make('quantity')
                                ->label(__('Quantity'))
                                ->numeric()
                                ->integer()
                                ->required()
                                ->minValue(1)
                                ->maxValue(fn (): int => $this->maxHandoverQuantity($record))
                                ->default(fn (): int => $this->maxHandoverQuantity($record))
                                ->helperText(function () use ($record): string {
                                    if ($record->isCupboardHandoverPath()) {
                                        return __('On hand: :count', [
                                            'count' => (int) ($record->variant?->stock_quantity ?? 0),
                                        ]);
                                    }

                                    return __('Arrived from supplier — stock is unchanged.');
                                }),
                        ];
                    })
                    ->action(function (MerchandiseOrderLine $record, array $data): void {
                        $max = $this->maxHandoverQuantity($record);
                        $quantity = $max === 1 ? 1 : (int) ($data['quantity'] ?? 0);

                        try {
                            app(HandOverMerchandiseOrderLineAction::class)(
                                $record,
                                $this->actor(),
                                $quantity,
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title(__('Could not hand over'))
                                ->body(collect($exception->errors())->flatten()->first())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title(__('Handed over'))
                            ->send();
                    }),
                Action::make('viewOrder')
                    ->label(__('Order'))
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->color(Palette::neutral())
                    ->url(fn (MerchandiseOrderLine $record): string => MerchandiseOrderResource::getUrl(
                        'view',
                        ['record' => $record->merchandise_order_id],
                    )),
            ])
            ->paginated([25, 50, 100]);
    }

    private function maxHandoverQuantity(MerchandiseOrderLine $record): int
    {
        $outstanding = $record->outstandingQuantity();

        if (! $record->isCupboardHandoverPath()) {
            return $outstanding;
        }

        return max(0, min($outstanding, (int) ($record->variant?->stock_quantity ?? 0)));
    }

    private function team(): Team
    {
        $team = Filament::getTenant();

        if (! $team instanceof Team) {
            throw ValidationException::withMessages([
                'team' => __('No team selected.'),
            ]);
        }

        return $team;
    }

    private function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'user' => __('You must be signed in.'),
            ]);
        }

        return $user;
    }
}
