<?php

namespace App\Filament\Teams\Resources\MerchandiseBackorders\Pages;

use App\Actions\SendMerchandiseBackorderAction;
use App\Actions\SyncMerchandiseBackorderDraftLinesAction;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Teams\Resources\MerchandiseBackorders\MerchandiseBackorderResource;
use App\Models\MerchandiseBackorder;
use App\Models\MerchandiseOrderLine;
use App\Models\MerchandiseSupplier;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseBackorderExporter;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * @property-read Schema $form
 */
class ManageMerchandiseBackorders extends Page
{
    protected static string $resource = MerchandiseBackorderResource::class;

    protected static ?string $title = 'Backorders';

    protected string $view = 'filament-panels::pages.page';

    #[Url]
    public ?string $supplierId = null;

    #[Url]
    public string $orderKey = 'draft';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(MerchandiseBackorderResource::canViewAny(), 403);

        if ($this->orderKey !== 'draft' && filled($this->orderKey)) {
            $order = MerchandiseBackorder::query()
                ->whereBelongsTo($this->team())
                ->whereKey($this->orderKey)
                ->first();

            if (! $order instanceof MerchandiseBackorder) {
                $this->orderKey = 'draft';
            } elseif ($order->isSent()) {
                $this->redirect(MerchandiseBackorderResource::getUrl('view', [
                    'record' => $order,
                ]));

                return;
            } else {
                $this->orderKey = 'draft';
                $this->supplierId = $order->merchandise_supplier_id;
            }
        }

        $this->form->fill([
            'supplier_id' => $this->supplierId,
            'order_key' => 'draft',
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Backorders');
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Choose supplier'))
                ->icon(Heroicon::OutlinedTruck)
                ->columns(1)
                ->columnSpanFull()
                ->extraAttributes(TourTarget::attributes('teams.merchandise.backorders.supplier'))
                ->schema([
                    Select::make('supplier_id')
                        ->label(__('Supplier'))
                        ->options(fn (): array => $this->supplierOptions())
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function (?string $state): void {
                            $this->supplierId = $state;
                            $this->orderKey = 'draft';
                            $this->data['order_key'] = 'draft';
                            $this->dispatch('tour-choice', accepted: $this->hasCandidates($state));
                        })
                        ->required(),
                    Select::make('order_key')
                        ->label(__('Order'))
                        ->options(fn (Get $get): array => $this->orderOptions($get('supplier_id')))
                        ->selectablePlaceholder(false)
                        ->live()
                        ->visible(fn (Get $get): bool => filled($get('supplier_id')))
                        ->afterStateUpdated(function (?string $state): void {
                            if (blank($state) || $state === 'draft') {
                                $this->orderKey = 'draft';

                                return;
                            }

                            $order = MerchandiseBackorder::query()
                                ->whereBelongsTo($this->team())
                                ->whereKey($state)
                                ->first();

                            if ($order instanceof MerchandiseBackorder && $order->isSent()) {
                                $this->redirect(MerchandiseBackorderResource::getUrl('view', [
                                    'record' => $order,
                                ]));

                                return;
                            }

                            $this->orderKey = 'draft';
                            $this->data['order_key'] = 'draft';
                        }),
                ]),
            Section::make(__('Current draft'))
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->columns(1)
                ->columnSpanFull()
                ->extraAttributes([
                    'class' => 'flush-table-panel',
                    ...TourTarget::attributes('teams.merchandise.backorders.board'),
                ])
                ->visible(fn (Get $get): bool => filled($get('supplier_id')))
                ->description(__('Tick lines to include. A draft is created when you include the first line.'))
                ->headerActions([
                    Action::make('send')
                        ->label(__('Send'))
                        ->icon(Heroicon::OutlinedPaperAirplane)
                        ->color('primary')
                        ->requiresConfirmation()
                        ->modalHeading(__('Send backorder'))
                        ->modalDescription(__('Sending locks this order with the lines you have included. You can then export those items as a CSV for your supplier.'))
                        ->disabled(fn (): bool => ! $this->draftHasLinesToSend())
                        ->extraAttributes(TourTarget::attributes('teams.merchandise.backorders.send'))
                        ->action(fn () => $this->sendDraft()),
                ])
                ->schema([
                    SchemaView::make('filament.teams.resources.merchandise-backorders.export-table')
                        ->viewData(fn (): array => [
                            'table' => $this->boardTable(),
                        ]),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form'),
        ]);
    }

    /**
     * Tour helper: keep the chosen supplier when it has lines to order, otherwise
     * switch to the first supplier that does so the draft board has something to show.
     */
    public function tourPrepareBoard(): void
    {
        if ($this->hasCandidates($this->supplierId ?? ($this->data['supplier_id'] ?? null))) {
            return;
        }

        $supplierId = collect(array_keys($this->supplierOptions()))
            ->map(fn (int|string $id): string => (string) $id)
            ->first(fn (string $id): bool => $this->hasCandidates($id));

        if ($supplierId === null) {
            return;
        }

        $this->supplierId = $supplierId;
        $this->orderKey = 'draft';
        $this->data['supplier_id'] = $this->supplierId;
        $this->data['order_key'] = 'draft';
    }

    public function toggleLine(string $lineId): void
    {
        $selected = collect($this->selectedLineIdsForCurrentDraft());

        if ($selected->contains($lineId)) {
            $selected = $selected->reject(fn (string $id): bool => $id === $lineId)->values();
        } else {
            $selected = $selected->push($lineId)->unique()->values();
        }

        $this->saveSelection($selected->values()->all());
    }

    public function toggleSelectAll(): void
    {
        $supplier = $this->supplier();

        if (! $supplier instanceof MerchandiseSupplier) {
            return;
        }

        $allIds = $this->candidates($supplier->getKey())
            ->map(fn (MerchandiseOrderLine $line): string => (string) $line->getKey())
            ->values();

        $selected = collect($this->selectedLineIdsForCurrentDraft());

        if ($allIds->isNotEmpty() && $selected->count() === $allIds->count()) {
            $this->saveSelection([]);

            return;
        }

        $this->saveSelection($allIds->values()->all());
    }

    /**
     * @param  list<string>  $selectedLineIds
     */
    public function saveSelection(array $selectedLineIds): void
    {
        $supplier = $this->supplier();
        $user = $this->actor();

        if (! $supplier instanceof MerchandiseSupplier) {
            return;
        }

        try {
            resolve(SyncMerchandiseBackorderDraftLinesAction::class)
                ->syncForSupplier($this->team(), $supplier, $user, $selectedLineIds);
        } catch (ValidationException $validationException) {
            Notification::make()
                ->danger()
                ->title(__('Could not update draft'))
                ->body(collect($validationException->errors())->flatten()->first())
                ->send();
        }
    }

    public function sendDraft(): void
    {
        $draft = $this->currentDraft();
        $user = $this->actor();

        if (! $draft instanceof MerchandiseBackorder) {
            return;
        }

        try {
            $sent = resolve(SendMerchandiseBackorderAction::class)($draft, $user);
        } catch (ValidationException $validationException) {
            Notification::make()
                ->danger()
                ->title(__('Could not send'))
                ->body(collect($validationException->errors())->flatten()->first())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title(__('Backorder sent'))
            ->send();

        $this->redirect(MerchandiseBackorderResource::getUrl('view', [
            'record' => $sent,
        ]));
    }

    /**
     * @return array{
     *     headers: list<string>,
     *     rows: list<array{id: string, selected: bool, cells: list<string|Htmlable>}>,
     *     editable: bool,
     *     goodsIn: bool
     * }
     */
    public function boardTable(): array
    {
        $exporter = resolve(MerchandiseBackorderExporter::class);
        $supplier = $this->supplier();

        if (! $supplier instanceof MerchandiseSupplier) {
            return ['headers' => [], 'rows' => [], 'editable' => true, 'goodsIn' => false];
        }

        $candidates = $this->candidates($supplier->getKey());

        return $exporter->board(
            lines: $candidates,
            selectedLineIds: $this->selectedLineIdsForCurrentDraft(),
            editable: true,
            showOnHandHint: true,
            goodsIn: false,
        );
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    private function draftHasLinesToSend(): bool
    {
        $draft = $this->currentDraft();

        return $draft instanceof MerchandiseBackorder
            && $draft->lines()->exists();
    }

    /**
     * Suppliers with draft-board candidates or any supplier order (draft or sent).
     *
     * @return array<string, string>
     */
    private function supplierOptions(): array
    {
        $team = $this->team();

        return MerchandiseSupplier::query()
            ->forTeam($team)
            ->where(function (Builder $suppliers) use ($team): void {
                $suppliers
                    ->whereHas(
                        'backorders',
                        fn (Builder $orders): Builder => $orders->whereBelongsTo($team),
                    )
                    ->orWhereExists(function ($query) use ($team): void {
                        $query->selectRaw('1')
                            ->from('merchandise_order_lines')
                            ->join(
                                'merchandise_items',
                                'merchandise_items.id',
                                '=',
                                'merchandise_order_lines.merchandise_item_id',
                            )
                            ->join(
                                'merchandise_orders',
                                'merchandise_orders.id',
                                '=',
                                'merchandise_order_lines.merchandise_order_id',
                            )
                            ->whereColumn(
                                'merchandise_items.merchandise_supplier_id',
                                'merchandise_suppliers.id',
                            )
                            ->where('merchandise_items.team_id', $team->getKey())
                            ->where('merchandise_orders.team_id', $team->getKey())
                            ->where('merchandise_orders.status', MerchandiseOrderStatus::Accepted)
                            ->whereNull('merchandise_order_lines.merchandise_backorder_id');
                    });
            })
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function orderOptions(?string $supplierId): array
    {
        if (blank($supplierId)) {
            return [];
        }

        $supplier = MerchandiseSupplier::query()
            ->forTeam($this->team())
            ->whereKey($supplierId)
            ->first();

        if (! $supplier instanceof MerchandiseSupplier) {
            return [];
        }

        $options = [
            'draft' => __('Current draft'),
        ];

        $sent = MerchandiseBackorder::query()
            ->whereBelongsTo($this->team())
            ->whereBelongsTo($supplier, 'supplier')
            ->sent()
            ->withCount([
                'lines',
                'lines as arrived_lines_count' => function (Builder $lines): void {
                    /** @var Builder<MerchandiseOrderLine> $lines */
                    $lines->arrived();
                },
            ])
            ->latest('sent_at')
            ->get();

        foreach ($sent as $order) {
            $when = $order->sent_at?->timezone(config('app.timezone'))?->format('j M Y H:i') ?? __('Sent');
            $total = (int) $order->lines_count;
            $arrived = (int) $order->arrived_lines_count;

            if ($total === 0) {
                $options[$order->getKey()] = __(':date (0 lines)', ['date' => $when]);

                continue;
            }

            if ($arrived === $total) {
                $options[$order->getKey()] = __(':date (complete)', ['date' => $when]);

                continue;
            }

            $options[$order->getKey()] = __(':date (:arrived/:total)', [
                'date' => $when,
                'arrived' => $arrived,
                'total' => $total,
            ]);
        }

        return $options;
    }

    /**
     * @return Collection<int, MerchandiseOrderLine>
     */
    private function candidates(?string $supplierId): Collection
    {
        return $this->candidatesQuery($supplierId)
            ?->with(['order.user', 'variant.optionValues.axis', 'item'])
            ->get()
            ?? collect();
    }

    private function hasCandidates(?string $supplierId): bool
    {
        return $this->candidatesQuery($supplierId)?->exists() ?? false;
    }

    /**
     * @return Builder<MerchandiseOrderLine>|null
     */
    private function candidatesQuery(?string $supplierId): ?Builder
    {
        if (blank($supplierId)) {
            return null;
        }

        $supplier = MerchandiseSupplier::query()
            ->forTeam($this->team())
            ->whereKey($supplierId)
            ->first();

        if (! $supplier instanceof MerchandiseSupplier) {
            return null;
        }

        return MerchandiseOrderLine::query()
            ->boardCandidatesForSupplier($this->team(), $supplier);
    }

    /**
     * @return list<string>
     */
    private function selectedLineIdsForCurrentDraft(): array
    {
        $draft = $this->currentDraft();

        if (! $draft instanceof MerchandiseBackorder) {
            return [];
        }

        return $draft->lines()->pluck('id')->map(fn (mixed $id): string => (string) $id)->values()->all();
    }

    private function currentDraft(): ?MerchandiseBackorder
    {
        $supplier = $this->supplier();

        if (! $supplier instanceof MerchandiseSupplier) {
            return null;
        }

        return MerchandiseBackorder::draftFor($this->team(), $supplier);
    }

    private function supplier(): ?MerchandiseSupplier
    {
        $supplierId = $this->supplierId ?? ($this->data['supplier_id'] ?? null);

        if (blank($supplierId)) {
            return null;
        }

        return MerchandiseSupplier::query()
            ->forTeam($this->team())
            ->whereKey($supplierId)
            ->first();
    }

    private function team(): Team
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Team, 404);

        return $tenant;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
