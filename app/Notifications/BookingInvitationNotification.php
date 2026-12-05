<?php

namespace App\Notifications;

use App\Enums\InboxAction;
use App\Enums\MailChannel;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\Team;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BookingInvitationNotification extends Notification implements ClearsWhenSubjectViewed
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
        return __('You’re invited to :booking', [
            'booking' => $this->booking->display_name,
        ]);
    }

    public function inboxBody(object $notifiable): string
    {
        $this->booking->loadMissing('venue');

        return collect([
            $this->booking->start_at === null
                ? null
                : $this->booking->start_at->copy()
                    ->timezone($this->booking->timezone)
                    ->locale(config('app.locale'))
                    ->format('j M Y, H:i'),
            $this->booking->venue?->name,
        ])->filter()->implode(' · ');
    }

    public function inboxUrl(object $notifiable): ?string
    {
        return BookingResource::getUrl('view', ['record' => $this->booking], panel: 'teams', tenant: $this->booking->team);
    }

    public function inboxChannel(): ?MailChannel
    {
        return MailChannel::BookingsMail;
    }

    public function inboxInAppOnly(): bool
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
     * @return list<InboxAction>
     */
    public function inboxActions(): array
    {
        return [InboxAction::BookingRespond];
    }

    public function inboxCollapses(): bool
    {
        return true;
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
        $rebuild = $data['rebuild'];

        return new self(Booking::query()->findOrFail($rebuild['booking_id']));
    }
}
