<?php

namespace App\Filament\Teams\Resources\MerchandiseBasketLines\Pages;

use App\Actions\AbandonMerchandiseBasketReopenAction;
use App\Actions\ClearMerchandiseBasketAction;
use App\Actions\SubmitMerchandiseOrderAction;
use App\Enums\MerchandiseLineIssue;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Support\RefreshesNavigationChrome;
use App\Filament\Teams\Resources\MerchandiseBasketLines\MerchandiseBasketLineResource;
use App\Filament\Teams\Resources\MerchandiseOrders\MerchandiseOrderResource;
use App\Filament\Teams\Resources\MerchandiseShops\MerchandiseShopResource;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Support\MarkSubjectInboxRead;
use App\Support\MerchandiseLineAvailability;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class ListMerchandiseBasketLines extends ListRecords
{
    protected static string $resource = MerchandiseBasketLineResource::class;

    public function mount(): void
    {
        parent::mount();

        $team = Filament::getTenant();
        $user = auth()->user();

        if ($team instanceof Team && $user instanceof User) {
            $meta = MerchandiseBasketMeta::query()
                ->where('team_id', $team->getKey())
                ->where('user_id', $user->getKey())
                ->first();

            if ($meta instanceof MerchandiseBasketMeta) {
                resolve(MarkSubjectInboxRead::class)($user, $meta);
            }
        }
    }

    public function getTitle(): string
    {
        return __('Basket');
    }

    /**
     * @return array<int|string, Htmlable|string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            MerchandiseShopResource::getUrl() => MerchandiseShopResource::getNavigationLabel() ?? __('Shop'),
            ...parent::getBreadcrumbs(),
        ];
    }

    public function getFooter(): ?View
    {
        return view('filament.resources.merchandise-basket-lines.footer', [
            'reopenOrder' => $this->reopenOrder(),
        ]);
    }

    public function getHeader(): ?View
    {
        $order = $this->reopenOrder();

        if (! $order instanceof MerchandiseOrder) {
            return null;
        }

        return view('filament.resources.merchandise-basket-lines.reopen-banner', [
            'order' => $order,
            'orderUrl' => MerchandiseOrderResource::getUrl('view', ['record' => $order]),
        ]);
    }

    public function continueShoppingAction(): Action
    {
        return Action::make('continueShopping')
            ->label(__('Continue shopping'))
            ->color('gray')
            ->url(fn (): string => MerchandiseShopResource::getUrl('index'));
    }

    public function submitOrderAction(): Action
    {
        return Action::make('submitOrder')
            ->label(fn (): string => $this->reopenOrder() instanceof MerchandiseOrder
                ? __('Submit changes')
                : __('Submit order'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading(fn (): string => $this->reopenOrder() instanceof MerchandiseOrder
                ? __('Submit changes')
                : __('Submit order'))
            ->modalDescription(fn (): Htmlable => $this->submitOrderConfirmationDescription())
            ->disabled(fn (): bool => ! $this->hasBasketLines() || $this->basketHasBlockingIssues())
            ->extraAttributes(TourTarget::attributes('teams.shop.submit-order'))
            ->action(function (): void {
                $team = Filament::getTenant();
                $user = auth()->user();

                if (! $team instanceof Team || ! $user instanceof User) {
                    return;
                }

                try {
                    $result = resolve(SubmitMerchandiseOrderAction::class)($team, $user);
                } catch (ValidationException $validationException) {
                    Notification::make()
                        ->title(collect($validationException->errors())->flatten()->first() ?: __('Could not submit order.'))
                        ->danger()
                        ->send();

                    return;
                }

                RefreshesNavigationChrome::dispatch($this);

                $order = $result['order'];
                $outcome = $result['outcome'];

                $title = match ($outcome) {
                    'unchanged' => __('Nothing changed — the order was left as it was.'),
                    'safe_applied' => __('Order updated'),
                    'resubmitted' => __('Order submitted for review'),
                    default => __('Order submitted'),
                };

                Notification::make()
                    ->title($title)
                    ->success()
                    ->send();

                $this->redirect(MerchandiseOrderResource::getUrl('view', ['record' => $order]));
            });
    }

    public function cancelReopenAction(): Action
    {
        return Action::make('cancelReopen')
            ->label(__('Cancel'))
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('Cancel amending this order?'))
            ->modalDescription(__('Your basket will be cleared and the order left unchanged.'))
            ->modalSubmitActionLabel(__('Cancel amend'))
            ->visible(fn (): bool => $this->reopenOrder() instanceof MerchandiseOrder)
            ->action(function (): void {
                $team = Filament::getTenant();
                $user = auth()->user();

                if (! $team instanceof Team || ! $user instanceof User) {
                    return;
                }

                $order = resolve(AbandonMerchandiseBasketReopenAction::class)($team, $user);

                RefreshesNavigationChrome::dispatch($this);

                Notification::make()
                    ->title(__('Amend cancelled'))
                    ->success()
                    ->send();

                if ($order instanceof MerchandiseOrder) {
                    $this->redirect(MerchandiseOrderResource::getUrl('view', ['record' => $order]));
                }
            });
    }

    public function removeAllItemsAction(): Action
    {
        return Action::make('removeAllItems')
            ->label(__('Remove all items'))
            ->link()
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Remove all items'))
            ->modalDescription(__('Remove every item from your basket?'))
            ->modalSubmitActionLabel(__('Remove all'))
            ->disabled(fn (): bool => ! $this->hasBasketLines())
            ->extraAttributes(TourTarget::attributes('teams.shop.remove-all'))
            ->extraModalWindowAttributes(TourTarget::attributes('teams.shop.remove-all-confirm'))
            ->action(function (): void {
                $team = Filament::getTenant();
                $user = auth()->user();

                if (! $team instanceof Team || ! $user instanceof User) {
                    return;
                }

                resolve(ClearMerchandiseBasketAction::class)($team, $user, restoreAmendingOrder: true);

                RefreshesNavigationChrome::dispatch($this);
                $this->resetTable();

                Notification::make()
                    ->title(__('Basket cleared'))
                    ->success()
                    ->send();
            });
    }

    public function reopenOrder(): ?MerchandiseOrder
    {
        $team = Filament::getTenant();
        $user = auth()->user();

        if (! $team instanceof Team || ! $user instanceof User) {
            return null;
        }

        $orderId = MerchandiseBasketMeta::reopenOrderId($team, $user);

        if (blank($orderId)) {
            return null;
        }

        $order = MerchandiseOrder::query()
            ->whereKey($orderId)
            ->where('team_id', $team->getKey())
            ->where('user_id', $user->getKey())
            ->first();

        return $order instanceof MerchandiseOrder ? $order : null;
    }

    private function hasBasketLines(): bool
    {
        $team = Filament::getTenant();
        $user = auth()->user();

        if (! $team instanceof Team || ! $user instanceof User) {
            return false;
        }

        return MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->exists();
    }

    private function basketHasBlockingIssues(): bool
    {
        $team = Filament::getTenant();
        $user = auth()->user();

        if (! $team instanceof Team || ! $user instanceof User) {
            return true;
        }

        return MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->with(['item', 'variant'])
            ->get()
            ->contains(fn (MerchandiseBasketLine $line): bool => MerchandiseLineAvailability::forBasketLine($line) instanceof MerchandiseLineIssue);
    }

    private function submitOrderConfirmationDescription(): Htmlable
    {
        $reopen = $this->reopenOrder();

        if ($reopen instanceof MerchandiseOrder) {
            $copy = $reopen->amendingFromStatus() === MerchandiseOrderStatus::Accepted
                ? __('Submitting may keep this order accepted if you only reduced or removed items, or send it back for manager review if you made other changes.')
                : __('Submitting will send this order for manager review again if you changed anything.');

            return new HtmlString('<p>'.e($copy).'</p>');
        }

        $team = Filament::getTenant();
        $managerCount = $team instanceof Team ? $team->activeManagers()->count() : 0;

        $review = $managerCount === 1
            ? __('Your team’s manager will review this order.')
            : __('Your team’s managers will review this order.');

        $cancel = __('After you submit, you can reopen the order from Orders to change it while it is waiting for review, or cancel it.');

        return new HtmlString(
            '<div class="space-y-2">'
            .'<p>'.e($review).'</p>'
            .'<p>'.e($cancel).'</p>'
            .'</div>'
        );
    }
}
