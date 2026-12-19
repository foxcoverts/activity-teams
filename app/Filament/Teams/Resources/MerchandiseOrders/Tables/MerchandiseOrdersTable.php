<?php

namespace App\Filament\Teams\Resources\MerchandiseOrders\Tables;

use App\Enums\MerchandiseOrderPaymentStatus;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Support\Tables\PersonColumn;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Tours\TourTarget;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

class MerchandiseOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.list'))
            ->columns([
                TextColumn::make('submitted_at')
                    ->label(__('Submitted'))
                    ->dateTime('j M Y H:i')
                    ->sortable(),
                PersonColumn::make('user.name')
                    ->label(__('Member'))
                    ->memberUrl()
                    ->visible(fn (): bool => self::viewerManagesTenant())
                    ->searchable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge(),
                TextColumn::make('payment_status')
                    ->label(__('Payment'))
                    ->badge()
                    ->state(fn (MerchandiseOrder $record): MerchandiseOrderPaymentStatus => $record->paymentStatus())
                    ->visible(fn (): bool => self::viewerManagesTenant()),
                TextColumn::make('total')
                    ->label(__('Total'))
                    ->state(fn (MerchandiseOrder $record): string => Number::currency(
                        $record->status === MerchandiseOrderStatus::Accepted
                            ? (float) $record->amount_due
                            : $record->total(),
                        'GBP',
                        'en_GB',
                    )),
            ])
            ->filters([
                EnumSelectFilter::make('status')
                    ->options(MerchandiseOrderStatus::class)
                    ->visible(fn (): bool => self::viewerManagesTenant()),
                EnumSelectFilter::make('payment')
                    ->label(__('Payment'))
                    ->options(MerchandiseOrderPaymentStatus::class)
                    ->onlyCases([
                        MerchandiseOrderPaymentStatus::Unpaid,
                        MerchandiseOrderPaymentStatus::Paid,
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        /** @var Builder<MerchandiseOrder> $query */
                        return match ($value) {
                            MerchandiseOrderPaymentStatus::Paid->value => $query->paid(),
                            MerchandiseOrderPaymentStatus::Unpaid->value => $query->unpaid(),
                            default => $query,
                        };
                    })
                    ->visible(fn (): bool => self::viewerManagesTenant()),
                TernaryFilter::make('invoice_update')
                    ->label(__('Payment request update'))
                    ->placeholder(__('All'))
                    ->trueLabel(__('Needs update'))
                    ->falseLabel(__('Does not need update'))
                    ->queries(
                        true: function (Builder $query): Builder {
                            /** @var Builder<MerchandiseOrder> $query */
                            return $query->treasurerInvoiceNeedsUpdate();
                        },
                        false: fn (Builder $query): Builder => $query->where(function (Builder $nested): void {
                            $nested->whereNull('treasurer_invoice_requested_at')
                                ->orWhereNull('treasurer_invoice_amount_due')
                                ->orWhereNotNull('paid_at')
                                ->orWhere('status', '!=', MerchandiseOrderStatus::Accepted)
                                ->orWhereColumn('amount_due', 'treasurer_invoice_amount_due');
                        }),
                        blank: fn (Builder $query): Builder => $query,
                    )
                    ->visible(fn (): bool => self::viewerManagesTenant()),
                TernaryFilter::make('needs_ordering')
                    ->label(__('Needs ordering'))
                    ->placeholder(__('All'))
                    ->trueLabel(__('Needs ordering'))
                    ->falseLabel(__('Does not need ordering'))
                    ->queries(
                        true: self::needsOrdering(...),
                        false: fn (Builder $query): Builder => $query->whereNot(self::needsOrdering(...)),
                        blank: fn (Builder $query): Builder => $query,
                    )
                    ->visible(fn (): bool => self::viewerManagesTenant()),
                SelectFilter::make('user_id')
                    ->label(__('Member'))
                    ->options(fn (): array => self::memberFilterOptions())
                    ->default('me')
                    ->placeholder(__('All'))
                    ->searchable()
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value) || $value === 'all') {
                            return $query;
                        }

                        if ($value === 'me') {
                            $user = auth()->user();

                            return $user instanceof User
                                ? $query->whereBelongsTo($user)
                                : $query->whereRaw('0 = 1');
                        }

                        return $query->where('user_id', $value);
                    })
                    ->visible(fn (): bool => self::viewerManagesTenant()),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('submitted_at', 'desc');
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    protected static function memberFilterOptions(): array
    {
        $team = Filament::getTenant();
        $user = auth()->user();

        if (! $team instanceof Team || ! $user instanceof User) {
            return [
                'me' => __('Me'),
                'all' => __('All'),
            ];
        }

        $members = User::query()
            ->whereHas(
                'teams',
                fn (Builder $teams): Builder => $teams->whereKey($team->getKey()),
            )
            ->whereKeyNot($user->getKey())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return [
            'all' => __('All'),
            'me' => __('Me'),
            __('Members') => $members,
        ];
    }

    /**
     * @param  Builder<MerchandiseOrder>  $query
     * @return Builder<MerchandiseOrder>
     */
    private static function needsOrdering(Builder $query): Builder
    {
        return $query->needsOrdering();
    }

    protected static function viewerManagesTenant(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team && (bool) auth()->user()?->manages($tenant);
    }
}
