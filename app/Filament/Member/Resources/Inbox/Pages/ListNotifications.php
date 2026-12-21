<?php

declare(strict_types=1);

namespace App\Filament\Member\Resources\Inbox\Pages;

use App\Filament\Inbox\RespondsFromInbox;
use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Filament\Support\RefreshesNavigationChrome;
use App\Models\User;
use App\Support\MemberDashboard;
use App\Support\PruneUnreachableInbox;
use Filament\Resources\Pages\ListRecords;

class ListNotifications extends ListRecords
{
    use RespondsFromInbox;

    protected static string $resource = InboxResource::class;

    public function mount(): void
    {
        $user = auth()->user();

        if ($user instanceof User) {
            PruneUnreachableInbox::forUser($user);
        }

        parent::mount();
    }

    public function markRead(string $id): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        resolve(MemberDashboard::class, ['user' => $user])->markRead([$id]);
        RefreshesNavigationChrome::dispatch($this);
        $this->dispatch('inbox-updated');
    }
}
