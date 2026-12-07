<?php

namespace App\Filament\Tasks;

use App\Enums\TaskStatus;
use App\Filament\Support\GlobalSearchDetail;
use App\Models\Task;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

trait SearchesTasksGlobally
{
    /**
     * Open tasks first (not started / in process), then soonest due date. Closed tasks follow.
     */
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $status = $query->getModel()->qualifyColumn('status');
        $due = $query->getModel()->qualifyColumn('due_at');
        $open = [
            TaskStatus::NeedsAction->value,
            TaskStatus::InProcess->value,
        ];
        $placeholders = implode(', ', array_fill(0, count($open), '?'));

        $query->reorder()
            ->orderByRaw("case when {$status} in ({$placeholders}) then 0 else 1 end", $open)
            ->orderByRaw("case when {$due} is null then 1 else 0 end")
            ->orderBy($due);
    }

    /**
     * Status, due time, and venue sit under the summary. On the member panel, the team name follows.
     *
     * @return list<HtmlString>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof Task) {
            return [];
        }

        $record->loadMissing('venue', 'team');

        $details = [];

        if ($record->status instanceof TaskStatus) {
            $details[] = GlobalSearchDetail::row(
                $record->status->getIcon(),
                $record->status->getLabel(),
            );
        }

        if ($record->due_at !== null) {
            $details[] = GlobalSearchDetail::row(
                Heroicon::OutlinedCalendarDays,
                localDate($record->due_at)->format('j M Y, H:i'),
            );
        }

        if (filled($record->venue?->name)) {
            $details[] = GlobalSearchDetail::row(Heroicon::OutlinedMapPin, (string) $record->venue->name);
        }

        return GlobalSearchDetail::withTeam($details, $record->team);
    }
}
