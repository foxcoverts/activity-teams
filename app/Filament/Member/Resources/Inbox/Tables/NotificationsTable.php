<?php

namespace App\Filament\Member\Resources\Inbox\Tables;

use App\Enums\MailGroup;
use App\Filament\Inbox\InboxRespondActions;
use App\Filament\Member\Resources\Inbox\Actions\DeleteSelectedNotificationsBulkAction;
use App\Filament\Member\Resources\Inbox\Actions\MarkAllReadAction;
use App\Filament\Member\Resources\Inbox\Actions\MarkSelectedReadBulkAction;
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
                SelectFilter::make('group')
                    ->label(__('Group'))
                    ->placeholder(__('All groups'))
                    ->options(collect(MailGroup::cases())
                        ->filter(fn (MailGroup $group): bool => $group->isReleased())
                        ->mapWithKeys(fn (MailGroup $group): array => [$group->value => $group->getLabel()])
                        ->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! filled($value)) {
                            return $query;
                        }

                        return $query->where(function (Builder $query) use ($value): void {
                            $query->where('data->group', $value)
                                ->orWhere(function (Builder $query) use ($value): void {
                                    $query->whereNull('data->group')
                                        ->where('data->mail_channel', 'like', $value.'.%');
                                });
                        });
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
