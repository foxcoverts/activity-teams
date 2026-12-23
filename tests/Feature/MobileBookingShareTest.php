<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Mail\BookingIcsRefreshMail;
use App\Models\Booking;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class MobileBookingShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_attendee_can_share_the_link_and_add_the_booking_to_their_calendar(): void
    {
        [$member, $booking] = $this->attending(BookingAttendeeStatus::Accepted);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-share')
            ->assertSeeHtml('data-mobile-sheet="share"');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.share.url', MobileUrl::filamentBooking($booking))
            ->assertJsonPath('booking.share.calendar_url', route('booking.show.ics', $booking))
            ->assertJsonPath('booking.share.email_invite_url', route('mobile.booking.email-invite', $booking));
    }

    public function test_someone_who_declined_can_share_the_link_but_gets_no_calendar_items(): void
    {
        [$member, $booking] = $this->attending(BookingAttendeeStatus::Declined);

        $this->actingAs($member);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.share.url', MobileUrl::filamentBooking($booking))
            ->assertJsonPath('booking.share.calendar_url', null)
            ->assertJsonPath('booking.share.email_invite_url', null);
    }

    public function test_email_me_the_invite_queues_the_calendar_email(): void
    {
        Mail::fake();
        [$member, $booking] = $this->attending(BookingAttendeeStatus::Accepted);

        $this->actingAs($member);

        $this->post(route('mobile.booking.email-invite', $booking))
            ->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHas('status', __('Booking details have been sent to your email address.'));

        Mail::assertQueued(BookingIcsRefreshMail::class, fn (BookingIcsRefreshMail $mail): bool => $mail->hasTo($member->email));
    }

    public function test_someone_who_declined_cannot_have_the_invite_emailed(): void
    {
        Mail::fake();
        [$member, $booking] = $this->attending(BookingAttendeeStatus::Declined);

        $this->actingAs($member);

        $this->post(route('mobile.booking.email-invite', $booking))->assertForbidden();

        Mail::assertNothingQueued();
    }

    /**
     * @return array{User, Booking}
     */
    private function attending(BookingAttendeeStatus $status): array
    {
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->forTeam($member->teams()->firstOrFail())->confirmed()->create();
        $booking->attendees()->attach($member->getKey(), ['status' => $status->value]);

        return [$member, $booking];
    }
}
