<?php

namespace App\Filament\Admin\Resources\Activities\RelationManagers;

use App\Filament\Admin\Resources\Activities\Schemas\ActivityAudienceForm;
use App\Filament\Qualifications\QualificationSchema;
use App\Filament\Support\RefreshesNavigationChrome;
use App\Models\Activity;
use App\Models\ActivityAudience;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Component;

class ActivityAudiencesRelationManager extends RelationManager
{
    protected static string $relationship = 'activityAudiences';

    protected static ?string $title = 'Audiences';

    protected static ?string $modelLabel = 'audience';

    public function form(Schema $schema): Schema
    {
        $components = ActivityAudienceForm::rowSchema(
            fn (?ActivityAudience $record): array => $this->audienceOptions($record),
            inRepeater: false,
        );

        $audienceSelect = $components[0] ?? null;
        assert($audienceSelect instanceof Select);

        $audienceSelect
            ->default(fn (): ?string => $this->onlyAudienceId())
            ->disabledOn('edit')
            ->dehydrated(fn (string $operation): bool => $operation === 'create');

        return $schema
            ->components([
                ...$components,
                Section::make(__('Centre qualifications'))
                    ->icon(Heroicon::OutlinedBuildingOffice2)
                    ->columns(1)
                    ->columnSpanFull()
                    ->visibleOn('edit')
                    ->description(function (?ActivityAudience $record): string {
                        $base = __('At venues that require centre qualifications, leads must also meet these rows in addition to the acceptable qualifications above. Scout permit rules are not replaced. Add at least one row, or remove the set.');

                        if (! $record instanceof ActivityAudience) {
                            return $base;
                        }

                        $record->loadMissing(['qualificationRequirements', 'centreRequirement']);

                        $hasScoutPermit = $record->qualificationRequirements->contains(
                            fn ($requirement): bool => $requirement->kind === 'scout_permit',
                        );

                        if ($hasScoutPermit && $record->centreRequirement === null) {
                            return $base.' '.__('This audience lists Scout permits. Add centre qualifications if you book venues that require them.');
                        }

                        return $base;
                    })
                    ->schema([
                        Repeater::make('centreRequirements')
                            ->relationship()
                            ->hiddenLabel()
                            ->maxItems(1)
                            ->defaultItems(0)
                            ->addActionLabel(__('Add centre qualifications'))
                            ->schema([
                                QualificationSchema::requirementRepeater(forCentre: true),
                            ])
                            ->itemLabel(__('Centre qualifications'))
                            ->collapsible()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (ActivityAudience $record): string => $record->audience?->name ?? __('Audience'))
            ->columns([
                TextColumn::make('audience.name')
                    ->label(__('Audience'))
                    ->searchable(),
                TextColumn::make('requirements')
                    ->label(__('Acceptable qualifications'))
                    ->state(function (ActivityAudience $record): string {
                        $record->loadMissing('qualificationRequirements');

                        if ($record->qualificationRequirements->isEmpty()) {
                            return __('This audience needs no qualifications.');
                        }

                        return $record->qualificationRequirements
                            ->map(fn ($requirement): string => (string) $requirement->summary)
                            ->implode(', ');
                    }),
                TextColumn::make('centre_requirements')
                    ->label(__('Centre qualifications'))
                    ->state(function (ActivityAudience $record): string {
                        $record->loadMissing('centreRequirement.qualificationRequirements');

                        $requirements = $record->centreRequirement?->qualificationRequirements;

                        if ($requirements === null || $requirements->isEmpty()) {
                            return __('None');
                        }

                        return $requirements
                            ->map(fn ($requirement): string => (string) $requirement->summary)
                            ->implode(', ');
                    }),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label(__('Add audience'))
                    ->modalHeading(__('Add audience'))
                    ->modalIcon(Heroicon::OutlinedMegaphone)
                    ->after(function (Component $livewire): void {
                        RefreshesNavigationChrome::dispatch($livewire);
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalIcon(Heroicon::OutlinedMegaphone)
                    ->after(function (ActivityAudience $record): void {
                        $record->loadMissing('centreRequirement.qualificationRequirements');

                        $centre = $record->centreRequirement;

                        if ($centre !== null && $centre->qualificationRequirements->isEmpty()) {
                            $centre->delete();
                        }
                    }),
                DeleteAction::make()
                    ->before(function (ActivityAudience $record, DeleteAction $action): void {
                        if ($record->isUsedByBookings()) {
                            Notification::make()
                                ->title(__('This audience is used by a booking.'))
                                ->danger()
                                ->send();

                            $action->halt();
                        }

                        $siblings = $record->activity?->activityAudiences()->count() ?? 0;

                        if ($siblings <= 1) {
                            Notification::make()
                                ->title(__('An activity must keep at least one audience.'))
                                ->danger()
                                ->send();

                            $action->halt();
                        }
                    })
                    ->after(function (Component $livewire): void {
                        RefreshesNavigationChrome::dispatch($livewire);
                    }),
            ]);
    }

    private function onlyAudienceId(): ?string
    {
        $options = $this->audienceOptions();

        if (count($options) !== 1) {
            return null;
        }

        return (string) array_key_first($options);
    }

    /**
     * @return array<string, string>
     */
    private function audienceOptions(?ActivityAudience $current = null): array
    {
        $owner = $this->getOwnerRecord();
        $used = $owner instanceof Activity
            ? $owner->activityAudiences()->pluck('audience_id')
            : collect();

        return ActivityAudienceForm::optionsExcluding($used, $current?->audience_id);
    }
}
