<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Venue;
use App\Support\BookingMailThread;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BookingMailThreadTest extends TestCase
{
    public function test_subject_uses_kind_activity_venue_and_start_without_end_time(): void
    {
        $booking = $this->booking();

        $subject = BookingMailThread::subject($booking, 'Updated');

        $this->assertStringContainsString('Updated:', $subject);
        $this->assertStringContainsString('Climbing', $subject);
        $this->assertStringContainsString('Fox Hall', $subject);
        $this->assertStringContainsString('Tue 1 Dec 2026 09:00', $subject);
        $this->assertStringNotContainsString('11:00', $subject);
        $this->assertNotSame(
            $subject,
            BookingMailThread::subject($booking, 'Confirmed'),
        );
    }

    public function test_reference_uses_booking_key_sequence_and_uid_host(): void
    {
        $booking = $this->booking();
        $booking->id = '01bookingtest000000000000';
        $booking->sequence = 0;

        $host = Str::afterLast((string) $booking->uid, '@');
        $reference = BookingMailThread::reference($booking);

        $this->assertSame(
            'booking-01bookingtest000000000000-sequence-0@'.$host,
            $reference,
        );
        $this->assertNotSame($booking->uid, $reference);

        $booking->sequence = 1;

        $this->assertNotSame($reference, BookingMailThread::reference($booking));
    }

    public function test_headers_reference_the_thread_id(): void
    {
        $booking = $this->booking();
        $booking->id = '01bookingtest000000000000';
        $booking->sequence = 2;

        $host = Str::afterLast((string) $booking->uid, '@');
        $headers = BookingMailThread::headers($booking);

        $this->assertSame(
            '<booking-01bookingtest000000000000-sequence-2@'.$host.'>',
            $headers->referencesString(),
        );
        $this->assertNull($headers->messageId);
        $this->assertArrayNotHasKey('In-Reply-To', $headers->text);
    }

    private function booking(): Booking
    {
        $booking = new Booking([
            'activity_label' => null,
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 11:00:00',
            'timezone' => 'Europe/London',
        ]);
        $booking->setRelation('activity', new Activity(['name' => 'Climbing']));
        $booking->setRelation('venue', new Venue(['name' => 'Fox Hall']));

        return $booking;
    }
}
