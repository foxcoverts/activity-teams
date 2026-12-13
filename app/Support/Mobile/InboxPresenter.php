<?php

namespace App\Support\Mobile;

use App\Models\InboxNotification;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * JSON + view rows for `/m/inbox` and `/m/data/inbox`.
 */
final class InboxPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @param  Collection<int, InboxNotification>  $notifications
     * @return list<array<string, mixed>>
     */
    public function collection(Collection $notifications): array
    {
        return $notifications
            ->map(fn (InboxNotification $notification): array => $this->one($notification))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function one(InboxNotification $notification): array
    {
        $destination = $notification->destinationUrl();
        $openUrl = route('mobile.inbox.show', $notification);
        $resolved = MobileUrl::preferMobile($destination);
        $isMobile = MobileUrl::isMobileDestination($destination);
        $timezone = $this->viewer->timezone ?? config('app.timezone');

        return [
            'id' => $notification->getKey(),
            'title' => $notification->title(),
            'context' => $notification->context(),
            'body' => $notification->body(),
            'unread' => $notification->read_at === null,
            'created_at' => $notification->created_at?->toIso8601String(),
            'when_label' => $notification->created_at?->timezone($timezone)->diffForHumans(),
            'open_url' => $openUrl,
            'destination_url' => $destination,
            'resolved_url' => $resolved,
            'opens_on_mobile' => $isMobile,
        ];
    }
}
