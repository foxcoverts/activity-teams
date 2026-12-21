<?php

namespace App\Filament\Teams\Resources\Tasks;

use App\Filament\Tasks\SearchesTasksGlobally;
use App\Filament\Teams\Resources\Tasks\Pages\CreateTask;
use App\Filament\Teams\Resources\Tasks\Pages\EditTask;
use App\Filament\Teams\Resources\Tasks\Pages\ListTasks;
use App\Filament\Teams\Resources\Tasks\Pages\ViewTask;
use App\Filament\Teams\Resources\Tasks\Schemas\TaskForm;
use App\Filament\Teams\Resources\Tasks\Schemas\TaskInfolist;
use App\Filament\Teams\Resources\Tasks\Tables\TasksTable;
use App\Models\Task;
use App\Models\Team;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TaskResource extends Resource
{
    use SearchesTasksGlobally;

    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $recordTitleAttribute = 'summary';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Tasks';

    protected static ?string $modelLabel = 'task';

    protected static ?string $pluralModelLabel = 'tasks';

    protected static ?string $slug = 'tasks';

    public static function form(Schema $schema): Schema
    {
        return TaskForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TaskInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TasksTable::configure($table);
    }

    /**
     * @return Builder<Task>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Task> $query */
        $query = parent::getEloquentQuery();

        return $query->with(['attendance.user']);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'view' => ViewTask::route('/{record}'),
            'edit' => EditTask::route('/{record}/edit'),
        ];
    }

    public static function currentTeam(): ?Team
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team ? $tenant : null;
    }
}
