<?php

namespace App\Notifications;

use App\Enums\MailChannel;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\Team;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use App\Support\BookingWhen;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BookingSessionReminderNotification extends Notification implements ClearsWhenSubjectViewed
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Booking $booking)
    {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        return __('Coming up: :booking', [
            'booking' => $this->booking->display_name,
        ]);
    }

    public function inboxBody(object $notifiable): string
    {
        return __('You said you can help with this booking. It is coming up soon.');
    }

    public function inboxContext(object $notifiable): ?string
    {
        if ($this->booking->start_at === null || $this->booking->end_at === null) {
            return null;
        }

        return BookingWhen::format($this->booking);
    }

    public function inboxUrl(object $notifiable): ?string
    {
        return BookingResource::getUrl('view', ['record' => $this->booking], panel: 'teams', tenant: $this->booking->team);
    }

    public function inboxChannel(): ?MailChannel
    {
        return MailChannel::BookingsReminders;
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
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        return new self(Booking::query()->whereKey($data['rebuild']['booking_id'])->firstOrFail());
    }
}
