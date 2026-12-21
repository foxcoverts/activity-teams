<?php

declare(strict_types=1);

namespace App\Filament\Member\Resources\Inbox\Pages;

use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Models\InboxNotification;
use App\Support\PruneUnreachableInbox;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

/**
 * Marks the notification read and redirects to its URL.
 *
 * Every sent inbox notification has a URL. Do not render the notice here unless a notice exists that cannot have a destination.
 * When the record it points at has been removed, the row is deleted and the reader returns to the inbox.
 */
class ViewNotification extends ViewRecord
{
    protected static string $resource = InboxResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if (! $this->record instanceof InboxNotification) {
            return;
        }

        if (PruneUnreachableInbox::prune(collect([$this->record]))->isEmpty()) {
            Notification::make()
                ->warning()
                ->title(__('No longer available'))
                ->body(__('What this notification linked to has been removed.'))
                ->send();

            $this->redirect(InboxResource::getUrl(panel: 'member'));

            return;
        }

        $this->record->markReadForDelivery();
        $this->redirect($this->record->data['url']);
    }
}
