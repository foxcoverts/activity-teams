<?php

namespace App\Filament\Teams\Resources\Tasks\Tables;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Support\Tables\PersonColumn;
use App\Filament\Support\Tables\PersonFilter;
use App\Filament\Tasks\TaskSummaryColumn;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Filament\Teams\Resources\Tasks\TaskStatusActions;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TasksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('due_at')
            ->columns([
                ViewColumn::make('complete')
                    ->label('')
                    ->view('filament.tasks.complete-control-column')
                    ->disabledClick()
                    ->alignCenter()
                    ->extraHeaderAttributes(['class' => 'task-complete-col'])
                    ->extraCellAttributes(['class' => 'task-complete-col'])
                    ->width('2.75rem'),
                TaskSummaryColumn::make(),
                PersonColumn::make('attendance.user.name')
                    ->label(__('To'))
                    ->size(32)
                    ->headingVisibleFrom('md')
                    ->description(fn (Task $record): ?string => $record->attendance?->status?->getLabel())
                    ->memberUrl()
                    ->grow(false),
                TextColumn::make('due_at')
                    ->label(__('Due'))
                    ->dateTime('j M Y, H:i')
                    ->timezone(fn (): string => auth()->user()?->timezoneName() ?? (string) config('app.timezone'))
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('venue.name')
                    ->label(__('Venue'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('-'),
            ])
            ->filters([
                PersonFilter::make('assignee')
                    ->label(__('To'))
                    ->relationship(
                        'attendance.user',
                        'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            /** @var Builder<User> $query */
                            $team = TaskResource::currentTeam();

                            if (! $team instanceof Team) {
                                return $query->whereRaw('0 = 1');
                            }

                            return $query->whereHas(
                                'taskAttendances',
                                fn (Builder $attendances): Builder => $attendances->whereHas(
                                    'task',
                                    fn (Builder $tasks): Builder => $tasks->whereBelongsTo($team),
                                ),
                            );
                        },
                        hasEmptyOption: true,
                    ),
                EnumSelectFilter::make('status')
                    ->options(TaskStatus::class)
                    ->multiple()
                    ->default([
                        TaskStatus::NeedsAction->value,
                        TaskStatus::InProcess->value,
                    ]),
                EnumSelectFilter::make('priority')
                    ->options(TaskPriority::class),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    ...TaskStatusActions::actions(),
                    DeleteAction::make(),
                ]),
            ])
            ->recordUrl(fn (Task $record): string => TaskResource::getUrl('view', ['record' => $record]));
    }
}
