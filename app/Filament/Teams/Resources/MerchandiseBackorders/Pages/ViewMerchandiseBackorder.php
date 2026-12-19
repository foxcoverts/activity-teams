<?php

namespace App\Filament\Teams\Resources\MerchandiseBackorders\Pages;

use App\Actions\ToggleMerchandiseOrderLineArrivedAction;
use App\Filament\Teams\Resources\MerchandiseBackorders\MerchandiseBackorderResource;
use App\Models\MerchandiseBackorder;
use App\Models\MerchandiseOrderLine;
use App\Models\User;
use App\Support\MerchandiseBackorderExporter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewMerchandiseBackorder extends ViewRecord
{
    protected static string $resource = MerchandiseBackorderResource::class;

    public function toggleArrived(string $lineId): void
    {
        $order = $this->sentOrder();

        if (! $order instanceof MerchandiseBackorder) {
            return;
        }

        $line = $order->lines()->whereKey($lineId)->first();

        if (! $line instanceof MerchandiseOrderLine) {
            return;
        }

        try {
            resolve(ToggleMerchandiseOrderLineArrivedAction::class)($line, $this->actor());
        } catch (ValidationException $validationException) {
            Notification::make()
                ->danger()
                ->title(__('Could not update goods in'))
                ->body(collect($validationException->errors())->flatten()->first())
                ->send();

            return;
        }

        $this->refreshRecordLines();
    }

    public function toggleArrivedSelectAll(): void
    {
        $order = $this->sentOrder();

        if (! $order instanceof MerchandiseBackorder) {
            return;
        }

        $order->loadMissing('lines');
        $lines = $order->lines;
        $allArrived = $lines->isNotEmpty() && $lines->every(
            fn (MerchandiseOrderLine $line): bool => $line->isArrived(),
        );
        $user = $this->actor();
        $toggle = resolve(ToggleMerchandiseOrderLineArrivedAction::class);

        try {
            foreach ($lines as $line) {
                $toggle($line, $user, ! $allArrived);
            }
        } catch (ValidationException $validationException) {
            Notification::make()
                ->danger()
                ->title(__('Could not update goods in'))
                ->body(collect($validationException->errors())->flatten()->first())
                ->send();

            return;
        }

        $this->refreshRecordLines();
    }

    /**
     * @return Action[]
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadCsv')
                ->label(__('Download CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (MerchandiseBackorder $record): bool => $record->lines()->exists())
                ->action(function (MerchandiseBackorder $record): StreamedResponse {
                    $exporter = resolve(MerchandiseBackorderExporter::class);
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
                ->url(fn (MerchandiseBackorder $record): string => MerchandiseBackorderResource::getUrl('index', [
                    'supplierId' => $record->merchandise_supplier_id,
                    'orderKey' => 'draft',
                ])),
        ];
    }

    private function sentOrder(): ?MerchandiseBackorder
    {
        $record = $this->getRecord();

        return $record instanceof MerchandiseBackorder && $record->isSent()
            ? $record
            : null;
    }

    private function refreshRecordLines(): void
    {
        $record = $this->getRecord();

        if ($record instanceof MerchandiseBackorder) {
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
