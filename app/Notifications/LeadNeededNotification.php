<?php

namespace App\Notifications;

use App\Enums\MailChannel;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Mail\LeadNeededMail;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Concerns\RecordsInbox;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;

class LeadNeededNotification extends Notification
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Booking $booking, public ?User $previousLead)
    {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        return __('Lead needed for :activity', [
            'activity' => $this->booking->activityTitle(),
        ]);
    }

    public function inboxBody(object $notifiable): string
    {
        $this->booking->loadMissing('venue');

        $schedule = collect([
            $this->booking->start_at === null
                ? null
                : $this->booking->start_at->copy()
                    ->timezone($this->booking->timezone)
                    ->locale(config('app.locale'))
                    ->format('j M Y, H:i'),
            $this->booking->venue?->name,
        ])->filter()->implode(' · ');

        if ($this->previousLead instanceof User) {
            $left = __(':name is no longer the lead instructor.', [
                'name' => $this->previousLead->name,
            ]);

            return filled($schedule) ? $left.' '.$schedule : $left;
        }

        return $schedule;
    }

    public function inboxCollapses(): bool
    {
        return true;
    }

    public function inboxUrl(object $notifiable): ?string
    {
        $team = $this->booking->team;

        if ($team === null) {
            return null;
        }

        return BookingResource::getUrl('view', ['record' => $this->booking], panel: 'teams', tenant: $team);
    }

    public function inboxChannel(): ?MailChannel
    {
        return MailChannel::BookingsUpdates;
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
            'previous_lead_id' => $this->previousLead?->getKey(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        $rebuild = $data['rebuild'];
        $booking = Booking::query()->findOrFail($rebuild['booking_id']);
        $previous = filled($rebuild['previous_lead_id'] ?? null)
            ? User::withTrashed()->find($rebuild['previous_lead_id'])
            : null;

        return new self($booking, $previous);
    }

    public function toMail(object $notifiable): Mailable
    {
        return new LeadNeededMail($this->booking, $this->previousLead);
    }
}
