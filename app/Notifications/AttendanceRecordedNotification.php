<?php

namespace App\Notifications;

use App\Enums\MailChannel;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Mail\AttendanceRecordedMail;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;

class AttendanceRecordedNotification extends Notification implements ClearsWhenSubjectViewed
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Booking $booking, public User $attendee)
    {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        $attendance = $this->booking->attendees()->whereKey($this->attendee->getKey())->first()?->attendance;
        $status = $attendance?->status?->getLabel() ?? __('updated');

        return __('Attendance recorded as :status for :activity', [
            'status' => $status,
            'activity' => $this->booking->activityTitle(),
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

    public function inboxSubject(): ?Booking
    {
        return $this->booking;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxRebuild(): array
    {
        return [
            'booking_id' => $this->booking->getKey(),
            'attendee_id' => $this->attendee->getKey(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        $rebuild = $data['rebuild'];

        return new self(
            Booking::query()->findOrFail($rebuild['booking_id']),
            User::query()->findOrFail($rebuild['attendee_id']),
        );
    }

    public function toMail(object $notifiable): Mailable
    {
        return new AttendanceRecordedMail($this->booking, $this->attendee);
    }
}
