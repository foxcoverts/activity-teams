<?php

namespace App\Notifications;

use App\Enums\TentativeTriage;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\Team;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ManagerAttentionNudgeNotification extends Notification implements ClearsWhenSubjectViewed
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Booking $booking,
        public TentativeTriage $triage,
        public Team $team,
    ) {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        return $this->triage->getLabel();
    }

    public function inboxBody(object $notifiable): string
    {
        return $this->booking->display_name;
    }

    public function inboxUrl(object $notifiable): ?string
    {
        return BookingResource::getUrl('view', ['record' => $this->booking], panel: 'teams', tenant: $this->team);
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
        return $this->team;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxRebuild(): array
    {
        return [
            'booking_id' => $this->booking->getKey(),
            'triage' => $this->triage->value,
            'team_id' => $this->team->getKey(),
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
            TentativeTriage::from($rebuild['triage']),
            Team::query()->whereKey($rebuild['team_id'])->firstOrFail(),
        );
    }
}
