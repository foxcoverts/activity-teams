<?php

namespace App\Filament\Teams\Resources\MerchandiseOrders\Tables;

use App\Enums\MerchandiseOrderPaymentStatus;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Support\Person;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Support\Tables\PersonColumn;
use App\Filament\Support\Tables\PersonFilter;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseAttention;
use App\Support\MerchandiseVat;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                    ->state(fn (MerchandiseOrder $record): string => MerchandiseVat::formatCurrency(
                        $record->status === MerchandiseOrderStatus::Accepted
                            ? (float) $record->amount_due
                            : $record->total(),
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
                SelectFilter::make('summary')
                    ->label(__('Summary'))
                    ->options(self::summaryFilterOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        /** @var Builder<MerchandiseOrder> $query */
                        return match ($value) {
                            'needs_ordering' => $query->needsOrdering(),
                            'invoice_update' => $query->treasurerInvoiceNeedsUpdate(),
                            default => $query,
                        };
                    })
                    ->indicateUsing(function (SelectFilter $filter, array $state): array {
                        $value = $state['value'] ?? null;
                        $label = is_string($value) ? ($filter->getOptions()[$value] ?? null) : null;

                        if (! is_string($label) || blank($label)) {
                            return [];
                        }

                        return [
                            Indicator::make($label)->color(Palette::uncertain()),
                        ];
                    })
                    ->visible(fn (): bool => self::viewerManagesTenant()),
                PersonFilter::make('user_id')
                    ->label(__('Member'))
                    ->options(fn (): array => self::memberFilterOptions())
                    ->default('me')
                    ->placeholder(__('All'))
                    ->getOptionLabelUsing(function (mixed $value): ?string {
                        if ($value === 'all') {
                            return __('All');
                        }

                        if ($value === 'me') {
                            return __('Me');
                        }

                        $person = Person::resolveId($value);

                        return $person instanceof User
                            ? Person::optionLabel($person)
                            : null;
                    })
                    ->indicateUsing(function (PersonFilter $filter, array $state): array {
                        $value = $state['value'] ?? null;

                        if (blank($value)) {
                            return [];
                        }

                        $label = match ($value) {
                            'all' => __('All'),
                            'me' => __('Me'),
                            default => Person::resolveId($value)?->name,
                        };
                        $prefix = $filter->getLabel();

                        return filled($label) && is_string($prefix)
                            ? [$prefix.': '.$label]
                            : [];
                    })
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

        $members = Person::optionsFor(
            User::query()
                ->whereHas(
                    'teams',
                    fn (Builder $teams): Builder => $teams->whereKey($team->getKey()),
                )
                ->whereKeyNot($user->getKey())
                ->orderBy('name')
                ->get(),
        );

        return [
            'all' => __('All'),
            'me' => __('Me'),
            __('Members') => $members,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function summaryFilterOptions(): array
    {
        $summaries = collect(MerchandiseAttention::summaries())->keyBy('key');

        return [
            'needs_ordering' => $summaries['needs_ordering']['label'],
            'invoice_update' => $summaries['update_invoice']['label'],
        ];
    }

    protected static function viewerManagesTenant(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team && (bool) auth()->user()?->manages($tenant);
    }
}
