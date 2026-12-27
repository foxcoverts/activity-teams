<?php

namespace App\Filament\Member\Resources\Tasks;

use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Member\Resources\Tasks\Pages\ListTasks;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Support\Tables\PersonColumn;
use App\Filament\Support\Tables\TeamColumn;
use App\Filament\Support\Tables\TeamFilter;
use App\Filament\Tasks\SearchesTasksGlobally;
use App\Filament\Tasks\TaskSummaryColumn;
use App\Filament\Teams\Resources\Tasks\TaskResource as TeamsTaskResource;
use App\Models\Task;
use App\Models\User;
use App\Support\MemberVisibleTasks;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TaskResource extends Resource
{
    use SearchesTasksGlobally;

    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'summary';

    protected static ?string $navigationLabel = 'Tasks';

    protected static ?string $modelLabel = 'task';

    protected static ?string $pluralModelLabel = 'tasks';

    protected static ?string $slug = 'tasks';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<Task>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return Task::query()->whereRaw('0 = 1');
        }

        return MemberVisibleTasks::query($user);
    }

    public static function viewUrl(Task $task): string
    {
        return TeamsTaskResource::getUrl('view', ['record' => $task], panel: 'teams', tenant: $task->team);
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        if (! $record instanceof Task || ! static::canView($record)) {
            return null;
        }

        return static::viewUrl($record);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Task $record): string => static::viewUrl($record))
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
                    ->placeholder(__('Unassigned'))
                    ->memberUrl()
                    ->grow(false)
                    ->visible(fn (HasTable $livewire): bool => $livewire instanceof ListTasks
                        && $livewire->activeTab === 'all'),
                TextColumn::make('due_at')
                    ->label(__('Due'))
                    ->dateTime('j M Y, H:i')
                    ->timezone(fn (): string => auth()->user()?->timezoneName() ?? (string) config('app.timezone'))
                    ->sortable()
                    ->placeholder('-'),
                TeamColumn::make('team.name')
                    ->label(__('Team'))
                    ->heading(false)
                    ->grow(false)
                    ->visible(fn (HasTable $livewire): bool => static::showsTeamMark($livewire)),
                TextColumn::make('response')
                    ->label(__('Your response'))
                    ->state(fn (Task $record): ?TaskAttendeeStatus => $record->attendance?->status)
                    ->badge()
                    ->visible(fn (HasTable $livewire): bool => ! $livewire instanceof ListTasks
                        || $livewire->activeTab !== 'all'),
                TextColumn::make('status')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                EnumSelectFilter::make('status')
                    ->options(TaskStatus::class)
                    ->multiple()
                    ->default([
                        TaskStatus::NeedsAction->value,
                        TaskStatus::InProcess->value,
                    ]),
                EnumSelectFilter::make('priority')
                    ->options(TaskPriority::class),
                TeamFilter::make('team_id')
                    ->label(__('Team'))
                    ->options(fn (): array => static::teamFilterOptions())
                    ->visible(fn (): bool => count(static::teamFilterOptions()) > 1),
            ])
            ->recordActions([
                ViewAction::make()
                    ->url(fn (Task $record): string => static::viewUrl($record)),
            ])
            ->defaultSort('due_at');
    }

    /**
     * @return array<string, string>
     */
    public static function teamFilterOptions(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        return MemberVisibleTasks::tasksEnabledTeams($user)
            ->pluck('name', 'id')
            ->all();
    }

    public static function showsTeamMark(HasTable $livewire): bool
    {
        return count(static::teamFilterOptions()) > 1
            && blank($livewire->getTableFilterState('team_id')['value'] ?? null);
    }

    /**
     * @return PageRegistration[]
     */
    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
        ];
    }
}
