<?php

namespace App\Filament\Teams\Resources\MerchandiseOrders\Schemas;

use App\Enums\MerchandiseOrderPaymentStatus;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Support\Infolists\PersonEntry;
use App\Models\MerchandiseOrder;
use App\Tours\TourTarget;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Number;

class MerchandiseOrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Order'))
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('Status'))
                            ->badge()
                            ->helperText(function (MerchandiseOrder $record): ?string {
                                if ($record->status === MerchandiseOrderStatus::Submitted && $record->isResubmission()) {
                                    $prior = $record->priorReviewStatus();

                                    return $prior === MerchandiseOrderStatus::Declined
                                        ? __('Resubmission — previously declined. Review the updated lines before accepting.')
                                        : __('Resubmission — previously accepted. The member changed the order and sent it for review again.');
                                }

                                return match ($record->status) {
                                    MerchandiseOrderStatus::Submitted => __('Waiting for a team manager to review this order.'),
                                    MerchandiseOrderStatus::Amending => __('The member is amending this order in their basket.'),
                                    MerchandiseOrderStatus::Accepted => $record->isUnpaid()
                                        ? __('This order is accepted. Payment is still to be arranged.')
                                        : ($record->isPaid() && (float) $record->amount_due <= 0
                                            ? __('This order is accepted. There is nothing to pay.')
                                            : __('This order is accepted.')),
                                    MerchandiseOrderStatus::Declined => __('This order needs a few changes. A manager can Review it to edit, discount, accept, or decline again, or the member can Reopen it into their basket.'),
                                    MerchandiseOrderStatus::Cancelled => __('This order was cancelled and will not go ahead.'),
                                };
                            }),
                        TextEntry::make('payment_status')
                            ->label(__('Payment'))
                            ->badge()
                            ->state(fn (MerchandiseOrder $record): MerchandiseOrderPaymentStatus => $record->paymentStatus())
                            ->visible(fn (MerchandiseOrder $record): bool => $record->paymentStatus() !== MerchandiseOrderPaymentStatus::None),
                        TextEntry::make('review_total')
                            ->label(__('Total due'))
                            ->state(fn (MerchandiseOrder $record): string => Number::currency(
                                (float) $record->loadMissing('lines')->total(),
                                'GBP',
                                'en_GB',
                            ))
                            ->visible(fn (MerchandiseOrder $record): bool => in_array(
                                $record->status,
                                [MerchandiseOrderStatus::Submitted, MerchandiseOrderStatus::Amending],
                                true,
                            ))
                            ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.amount-due')),
                        TextEntry::make('amount_due')
                            ->label(__('Amount due'))
                            ->formatStateUsing(fn (mixed $state): string => Number::currency((float) $state, 'GBP', 'en_GB'))
                            ->visible(fn (MerchandiseOrder $record): bool => $record->status === MerchandiseOrderStatus::Accepted)
                            ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.amount-due')),
                        TextEntry::make('submitted_at')
                            ->label(__('Submitted'))
                            ->dateTime('j M Y H:i')
                            ->placeholder('-'),
                        TextEntry::make('accepted_at')
                            ->label(__('Accepted'))
                            ->dateTime('j M Y H:i')
                            ->placeholder('-')
                            ->visible(fn (MerchandiseOrder $record): bool => $record->status === MerchandiseOrderStatus::Accepted),
                        TextEntry::make('paid_at')
                            ->label(__('Paid'))
                            ->dateTime('j M Y H:i')
                            ->placeholder('-')
                            ->visible(fn (MerchandiseOrder $record): bool => $record->isPaid()),
                        TextEntry::make('declined_at')
                            ->label(__('Declined'))
                            ->dateTime('j M Y H:i')
                            ->placeholder('-')
                            ->visible(fn (MerchandiseOrder $record): bool => $record->status === MerchandiseOrderStatus::Declined),
                        TextEntry::make('decline_reason')
                            ->label(__('Reason'))
                            ->placeholder('-')
                            ->visible(fn (MerchandiseOrder $record): bool => $record->status === MerchandiseOrderStatus::Declined),
                        TextEntry::make('acceptance_note')
                            ->label(__('Manager note'))
                            ->placeholder('-')
                            ->visible(fn (MerchandiseOrder $record): bool => filled($record->acceptance_note)),
                        PersonEntry::make('user.name')
                            ->label(__('Member'))
                            ->memberUrl(),
                    ]),
            ]);
    }
}
