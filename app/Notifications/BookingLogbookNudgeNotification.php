<?php

namespace App\Notifications;

use App\Enums\MailChannel;
use App\Filament\Member\Pages\Logbook;
use App\Models\Booking;
use App\Models\Team;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BookingLogbookNudgeNotification extends Notification implements ClearsWhenSubjectViewed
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
        return __('Add to your logbook');
    }

    public function inboxBody(object $notifiable): string
    {
        return $this->booking->display_name;
    }

    public function inboxUrl(object $notifiable): ?string
    {
        return Logbook::getUrl(panel: 'member');
    }

    public function inboxChannel(): ?MailChannel
    {
        return MailChannel::BookingsLogbook;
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
