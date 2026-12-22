<?php

namespace App\Filament\Teams\Resources\MerchandiseOrders\Pages;

use App\Actions\CancelMerchandiseOrderAction;
use App\Actions\MarkMerchandiseOrderPaidAction;
use App\Actions\ReopenMerchandiseOrderAction;
use App\Actions\ReorderMerchandiseOrderAction;
use App\Actions\RequestMerchandiseOrderTreasurerInvoiceAction;
use App\Actions\RestoreDeclinedMerchandiseOrderForReviewAction;
use App\Filament\Teams\Resources\MerchandiseBasketLines\MerchandiseBasketLineResource;
use App\Filament\Teams\Resources\MerchandiseHistories\MerchandiseHistoryResource;
use App\Filament\Teams\Resources\MerchandiseOrders\MerchandiseOrderResource;
use App\Models\MerchandiseOrder;
use App\Models\User;
use App\Support\MarkSubjectInboxRead;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class ViewMerchandiseOrder extends ViewRecord
{
    protected static string $resource = MerchandiseOrderResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $user = auth()->user();
        $order = $this->getRecord();

        if ($user instanceof User && $order instanceof MerchandiseOrder) {
            resolve(MarkSubjectInboxRead::class)($user, $order);
        }
    }

    #[On('merchandise-order-totals-updated')]
    public function refreshAfterTotalsChange(): void
    {
        $record = $this->getRecord();

        if ($record instanceof MerchandiseOrder) {
            $record->refresh()->unsetRelation('lines');
        }
    }

    /**
     * @return Action[]
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewIssued')
                ->label(__('Issued history'))
                ->icon(Heroicon::OutlinedGift)
                ->extraAttributes(TourTarget::attributes('teams.merchandise.orders.issued-history'))
                ->url(function (): ?string {
                    $record = $this->getRecord();

                    if (! $record instanceof MerchandiseOrder) {
                        return null;
                    }

                    // ListRecords exposes tableFilters on the query string as `filters`.
                    return MerchandiseHistoryResource::getUrl('index', [
                        'filters' => [
                            'user_id' => [
                                'value' => $record->user_id,
                            ],
                        ],
                    ]);
                })
                ->visible(function (): bool {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    if (! $record instanceof MerchandiseOrder || ! $user instanceof User) {
                        return false;
                    }

                    $record->loadMissing('team');

                    return $user->manages($record->team);
                }),
            Action::make('markPaid')
                ->label(__('Mark paid'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color(Palette::positive())
                ->requiresConfirmation()
                ->modalHeading(__('Mark order paid'))
                ->modalDescription(__('Confirm that payment has been received for this order.'))
                ->visible(function (): bool {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    return $record instanceof MerchandiseOrder
                        && $user instanceof User
                        && $user->can('markPaid', $record);
                })
                ->action(function (): void {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    if (! $record instanceof MerchandiseOrder || ! $user instanceof User) {
                        return;
                    }

                    try {
                        resolve(MarkMerchandiseOrderPaidAction::class)($record, $user);
                    } catch (ValidationException $validationException) {
                        Notification::make()
                            ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not mark order as paid.'))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('Order marked as paid'))
                        ->success()
                        ->send();

                    $this->getRecord()->refresh();
                }),
            Action::make('requestTreasurerInvoice')
                ->label(function (): string {
                    $record = $this->getRecord();

                    return $record instanceof MerchandiseOrder && $record->treasurerInvoiceNeedsUpdate()
                        ? __('Update payment request')
                        : __('Ask treasurer to arrange payment');
                })
                ->icon(Heroicon::OutlinedEnvelope)
                ->modalHeading(function (): string {
                    $record = $this->getRecord();

                    return $record instanceof MerchandiseOrder && $record->treasurerInvoiceNeedsUpdate()
                        ? __('Update payment request')
                        : __('Ask treasurer to arrange payment');
                })
                ->modalIcon(Heroicon::OutlinedEnvelope)
                ->modalDescription(function (): string {
                    $record = $this->getRecord();

                    return $record instanceof MerchandiseOrder && $record->treasurerInvoiceNeedsUpdate()
                        ? __('The member changed their order, so the amount due is now different. Ask the treasurer to update the payment request. The member and you are copied. Reply-To is you.')
                        : __('Asks the treasurer to arrange payment with the member. The member and you are copied. Reply-To is you.');
                })
                ->fillForm(function (): array {
                    $record = $this->getRecord();

                    if (! $record instanceof MerchandiseOrder) {
                        return [];
                    }

                    $record->loadMissing('team');

                    return [
                        'treasurer_email' => $record->team?->treasurer_email,
                    ];
                })
                ->schema([
                    TextInput::make('treasurer_email')
                        ->label(__('Treasurer email'))
                        ->email()
                        ->required()
                        ->maxLength(255),
                ])
                ->visible(function (): bool {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    return $record instanceof MerchandiseOrder
                        && $user instanceof User
                        && $user->can('requestTreasurerInvoice', $record);
                })
                ->action(function (array $data): void {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    if (! $record instanceof MerchandiseOrder || ! $user instanceof User) {
                        return;
                    }

                    try {
                        resolve(RequestMerchandiseOrderTreasurerInvoiceAction::class)(
                            $record,
                            $user,
                            (string) ($data['treasurer_email'] ?? ''),
                        );
                    } catch (ValidationException $validationException) {
                        Notification::make()
                            ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not send the request.'))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('Payment request queued'))
                        ->success()
                        ->send();

                    $this->getRecord()->refresh();
                }),
            Action::make('review')
                ->label(__('Review'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading(__('Return to review?'))
                ->modalDescription(__('This returns the order to Submitted so you can edit, discount, accept, or decline again.'))
                ->modalSubmitActionLabel(__('Review'))
                ->visible(function (): bool {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    return $record instanceof MerchandiseOrder
                        && $user instanceof User
                        && $user->can('restoreForReview', $record);
                })
                ->action(function (): void {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    if (! $record instanceof MerchandiseOrder || ! $user instanceof User) {
                        return;
                    }

                    try {
                        resolve(RestoreDeclinedMerchandiseOrderForReviewAction::class)($record, $user);
                    } catch (ValidationException $validationException) {
                        Notification::make()
                            ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not return this order for review.'))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('Order returned for review'))
                        ->success()
                        ->send();

                    // Remount the page (and Items relation manager) so Accept / Decline / edit
                    // appear immediately with the new Submitted status.
                    $this->redirect(static::getUrl(['record' => $this->getRecord()]));
                }),
            Action::make('reopen')
                ->label(__('Reopen'))
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading(__('Reopen in basket?'))
                ->modalDescription(__('This copies the order into your basket so you can change it. Any items already in your basket will be replaced. The order will pause until you submit or cancel.'))
                ->modalSubmitActionLabel(__('Reopen'))
                ->visible(function (): bool {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    return $record instanceof MerchandiseOrder
                        && $user instanceof User
                        && $user->can('reopen', $record)
                        && ! $user->can('restoreForReview', $record);
                })
                ->action(function (): void {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    if (! $record instanceof MerchandiseOrder || ! $user instanceof User) {
                        return;
                    }

                    try {
                        resolve(ReopenMerchandiseOrderAction::class)($record, $user, replaceExisting: true);
                    } catch (ValidationException $validationException) {
                        Notification::make()
                            ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not reopen order.'))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('Order opened in your basket'))
                        ->success()
                        ->send();

                    $this->redirect(MerchandiseBasketLineResource::getUrl('index'));
                }),
            Action::make('reorder')
                ->label(__('Reorder'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading(__('Copy to basket?'))
                ->modalDescription(__('This starts a new order from these items. Any items already in your basket will be replaced. The existing order is left unchanged.'))
                ->modalSubmitActionLabel(__('Copy to basket'))
                ->visible(function (): bool {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    return $record instanceof MerchandiseOrder
                        && $user instanceof User
                        && $user->can('reorder', $record);
                })
                ->action(function (): void {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    if (! $record instanceof MerchandiseOrder || ! $user instanceof User) {
                        return;
                    }

                    try {
                        resolve(ReorderMerchandiseOrderAction::class)($record, $user, replaceExisting: true);
                    } catch (ValidationException $validationException) {
                        Notification::make()
                            ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not reorder.'))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('Items copied to your basket'))
                        ->success()
                        ->send();

                    $this->redirect(MerchandiseBasketLineResource::getUrl('index'));
                }),
            Action::make('cancel')
                ->label(__('Cancel order'))
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(__('Cancel order'))
                ->modalDescription(function (): string {
                    $record = $this->getRecord();

                    if ($record instanceof MerchandiseOrder && $record->isPaid()) {
                        return __('Cancel this paid order? Please sort any refund or payment adjustment with the treasurer and member outside the app.');
                    }

                    return __('Cancel this order? It will not go ahead.');
                })
                ->visible(function (): bool {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    return $record instanceof MerchandiseOrder
                        && $user instanceof User
                        && $user->can('cancel', $record);
                })
                ->action(function (): void {
                    $record = $this->getRecord();
                    $user = auth()->user();

                    if (! $record instanceof MerchandiseOrder || ! $user instanceof User) {
                        return;
                    }

                    try {
                        resolve(CancelMerchandiseOrderAction::class)(
                            $record,
                            $user,
                            allowManager: $user->manages($record->team),
                        );
                    } catch (ValidationException $validationException) {
                        Notification::make()
                            ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not cancel order.'))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('Order cancelled'))
                        ->success()
                        ->send();
                }),
        ];
    }
}
