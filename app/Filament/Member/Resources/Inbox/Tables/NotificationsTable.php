<?php

namespace App\Filament\Member\Resources\Inbox\Tables;

use App\Enums\MailGroup;
use App\Filament\Inbox\InboxRespondActions;
use App\Filament\Member\Resources\Inbox\Actions\DeleteSelectedNotificationsBulkAction;
use App\Filament\Member\Resources\Inbox\Actions\MarkAllReadAction;
use App\Filament\Member\Resources\Inbox\Actions\MarkSelectedReadBulkAction;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Models\InboxNotification;
use App\Tours\TourTarget;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NotificationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->extraAttributes([
                'class' => 'inbox-notifications',
                ...TourTarget::attributes('member.inbox.list'),
            ])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(__('No notifications'))
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('read_at is null desc')
                ->orderByDesc('created_at'))
            ->recordUrl(null)
            ->recordClasses(fn (InboxNotification $record): array => $record->read_at === null ? [] : [
                'inbox-notification--read',
            ])
            ->columns([
                ViewColumn::make('notification')
                    ->label(__('Notification'))
                    ->view('filament.member.inbox.notification-column')
                    ->verticallyAlignStart()
                    ->grow()
                    ->disabledClick(),
            ])
            ->filters([
                SelectFilter::make('read_state')
                    ->label(__('Status'))
                    ->placeholder(__('All'))
                    ->options([
                        'unread' => __('Unread'),
                        'read' => __('Read'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'unread' => $query->whereNull('read_at'),
                            'read' => $query->whereNotNull('read_at'),
                            default => $query,
                        };
                    }),
                EnumSelectFilter::make('group')
                    ->label(__('Group'))
                    ->placeholder(__('All groups'))
                    ->options(MailGroup::class)
                    ->onlyCases(array_filter(MailGroup::cases(), fn (MailGroup $group): bool => $group->isReleased()))
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! filled($value)) {
                            return $query;
                        }

                        return $query->where('data->group', $value);
                    }),
            ])
            ->recordActions(InboxRespondActions::recordActions())
            ->toolbarActions([
                MarkAllReadAction::make(),
                MarkSelectedReadBulkAction::make(),
                DeleteSelectedNotificationsBulkAction::make(),
            ]);
    }
}
