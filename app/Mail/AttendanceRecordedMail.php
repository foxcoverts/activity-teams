<?php

namespace App\Mail;

use App\Enums\MailGroup;
use App\Filament\Member\Resources\Bookings\BookingResource as MemberBookingResource;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Support\AttendanceResponseLinks;
use App\Support\BookingMailThread;
use App\Support\MailPreference;
use App\Support\MailReplyTo;
use App\Support\TeamMailIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class AttendanceRecordedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public ?BookingAttendance $attendance = null;

    public function __construct(
        public Booking $booking,
        public User $attendee,
    ) {
        $this->afterCommit();
        $this->booking->loadMissing(['activity', 'audience', 'venue', 'team']);
        $this->attendance = $booking->attendees()->whereKey($attendee->getKey())->first()?->attendance;
    }

    public function envelope(): Envelope
    {
        $this->booking->loadMissing('team');
        $operational = MailReplyTo::booking($this->booking);
        $envelope = new Envelope(
            replyTo: [$operational],
            subject: BookingMailThread::subject($this->booking, __('Attendance')),
        );

        if ($this->booking->team === null) {
            return $envelope;
        }

        return TeamMailIdentity::applyToEnvelope($envelope, $this->booking->team, $operational);
    }

    public function headers(): Headers
    {
        return BookingMailThread::headers($this->booking);
    }

    public function content(): Content
    {
        $token = $this->attendance?->token;

        return new Content(
            markdown: 'mail.booking.attendance-recorded',
            with: [
                'booking' => $this->booking,
                'attendance' => $this->attendance,
                'choiceUrls' => AttendanceResponseLinks::choices($this->booking, $this->attendee, $this->attendance),
                'respondUrl' => filled($token) && $this->booking->acceptsInvites()
                    ? route('respond', [
                        $this->booking,
                        $this->attendee,
                        'invite' => $token,
                        'sequence' => $this->booking->sequence,
                    ])
                    : null,
                'bookingUrl' => $this->booking->team === null
                    ? null
                    : MemberBookingResource::viewUrl($this->booking),
                ...MailPreference::footerViewData($this->attendee, MailGroup::Bookings, $this->booking),
            ],
        );
    }
}
