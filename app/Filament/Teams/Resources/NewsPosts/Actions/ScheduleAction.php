<?php

namespace App\Filament\Teams\Resources\NewsPosts\Actions;

use App\Enums\NewsPostStatus;
use App\Models\NewsPost;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

class ScheduleAction
{
    public static function make(): Action
    {
        return Action::make('schedule')
            ->label(__('Schedule'))
            ->color(NewsPostStatus::Scheduled->getColor())
            ->icon(NewsPostStatus::Scheduled->getIcon())
            ->modalHeading(__('Schedule'))
            ->modalIcon(NewsPostStatus::Scheduled->getIcon())
            ->visible(fn (NewsPost $record): bool => is_null($record->deleted_at)
                && is_null($record->published_at)
                && auth()->user()->can('update', $record))
            ->schema([
                DateTimePicker::make('published_at')
                    ->label(__('Publish at'))
                    ->seconds(false)
                    ->live()
                    ->required()
                    ->default(fn (): Carbon => now()->seconds(0)),
                Toggle::make('confirm_past')
                    ->label(__('This date is in the past'))
                    ->helperText(__('The post will appear in the feed without notifying members.'))
                    ->visible(fn (Get $get): bool => filled($get('published_at'))
                        && Date::parse($get('published_at'))->lt(now())),
            ])
            ->modalSubmitActionLabel(__('Schedule'))
            ->action(function (NewsPost $record, array $data, Action $action): void {
                $publishedAt = Date::parse($data['published_at'])->seconds(0);
                $confirmPast = (bool) ($data['confirm_past'] ?? false);

                if ($publishedAt->lt(now()) && ! $confirmPast) {
                    Notification::make()
                        ->danger()
                        ->title(__('Confirm that this date is in the past.'))
                        ->send();
                    $action->halt();
                }

                $record->scheduleAt($publishedAt, $confirmPast);
            });
    }
}
