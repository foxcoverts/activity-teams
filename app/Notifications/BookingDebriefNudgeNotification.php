<?php

namespace App\Notifications;

use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\Team;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BookingDebriefNudgeNotification extends Notification implements ClearsWhenSubjectViewed
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Booking $booking,
        public bool $week = false,
    ) {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        return $this->week ? __('Debrief still due') : __('Debrief due');
    }

    public function inboxBody(object $notifiable): string
    {
        return $this->booking->display_name;
    }

    public function inboxUrl(object $notifiable): ?string
    {
        $team = $this->booking->team;

        if ($team !== null) {
            return BookingResource::getUrl('view', ['record' => $this->booking], panel: 'teams', tenant: $team);
        }

        return \App\Filament\Member\Resources\Bookings\BookingResource::getUrl(
            'view',
            ['record' => $this->booking],
            panel: 'member',
        );
    }

    public function inboxAlwaysEmailable(): bool
    {
        return true;
    }

    public function inboxInAppOnly(): bool
    {
        return true;
    }

    public function inboxCollapses(): bool
    {
        return true;
    }

    public function inboxSubject(): ?Booking
    {
        return $this->booking;
    }

    public function inboxTeam(?object $notifiable = null): ?Team
    {
        return $this->booking->team;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxRebuild(): array
    {
        return [
            'booking_id' => $this->booking->getKey(),
            'week' => $this->week,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        $rebuild = $data['rebuild'];

        return new self(
            Booking::query()->whereKey($rebuild['booking_id'])->firstOrFail(),
            (bool) ($rebuild['week'] ?? false),
        );
    }
}
