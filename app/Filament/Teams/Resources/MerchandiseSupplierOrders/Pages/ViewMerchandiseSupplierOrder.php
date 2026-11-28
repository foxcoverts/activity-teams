<?php

namespace App\Filament\Teams\Resources\MerchandiseSupplierOrders\Pages;

use App\Actions\ToggleMerchandiseOrderLineArrivedAction;
use App\Filament\Teams\Resources\MerchandiseSupplierOrders\MerchandiseSupplierOrderResource;
use App\Models\MerchandiseOrderLine;
use App\Models\MerchandiseSupplierOrder;
use App\Models\User;
use App\Support\MerchandiseSupplierOrderExporter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewMerchandiseSupplierOrder extends ViewRecord
{
    protected static string $resource = MerchandiseSupplierOrderResource::class;

    public function toggleArrived(string $lineId): void
    {
        $order = $this->sentOrder();

        if (! $order instanceof MerchandiseSupplierOrder) {
            return;
        }

        $line = $order->lines()->whereKey($lineId)->first();

        if (! $line instanceof MerchandiseOrderLine) {
            return;
        }

        try {
            app(ToggleMerchandiseOrderLineArrivedAction::class)($line, $this->actor());
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title(__('Could not update goods in'))
                ->body(collect($exception->errors())->flatten()->first())
                ->send();

            return;
        }

        $this->refreshRecordLines();
    }

    public function toggleArrivedSelectAll(): void
    {
        $order = $this->sentOrder();

        if (! $order instanceof MerchandiseSupplierOrder) {
            return;
        }

        $order->loadMissing('lines');
        $lines = $order->lines;
        $allArrived = $lines->isNotEmpty() && $lines->every(
            fn (MerchandiseOrderLine $line): bool => $line->isArrived(),
        );
        $user = $this->actor();
        $toggle = app(ToggleMerchandiseOrderLineArrivedAction::class);

        try {
            foreach ($lines as $line) {
                $toggle($line, $user, ! $allArrived);
            }
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title(__('Could not update goods in'))
                ->body(collect($exception->errors())->flatten()->first())
                ->send();

            return;
        }

        $this->refreshRecordLines();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadCsv')
                ->label(__('Download CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => $this->getRecord()->lines()->exists())
                ->action(function (): StreamedResponse {
                    /** @var MerchandiseSupplierOrder $record */
                    $record = $this->getRecord();
                    $exporter = app(MerchandiseSupplierOrderExporter::class);
                    $csv = $exporter->toCsv($record);

                    return response()->streamDownload(
                        function () use ($csv): void {
                            echo $csv;
                        },
                        $exporter->csvFilename($record),
                        ['Content-Type' => 'text/csv; charset=UTF-8'],
                    );
                }),
            Action::make('backToBoard')
                ->label(__('Back to board'))
                ->icon(Heroicon::OutlinedArrowLeft)
                ->url(fn (): string => MerchandiseSupplierOrderResource::getUrl('index', [
                    'supplierId' => $this->getRecord()->merchandise_supplier_id,
                    'orderKey' => 'draft',
                ])),
        ];
    }

    private function sentOrder(): ?MerchandiseSupplierOrder
    {
        $record = $this->getRecord();

        return $record instanceof MerchandiseSupplierOrder && $record->isSent()
            ? $record
            : null;
    }

    private function refreshRecordLines(): void
    {
        $record = $this->getRecord();

        if ($record instanceof MerchandiseSupplierOrder) {
            $record->unsetRelation('lines');
        }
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
