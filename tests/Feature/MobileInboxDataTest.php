<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileInboxDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_read_mobile_inbox_data(): void
    {
        $this->getJson(route('mobile.data.inbox'))
            ->assertUnauthorized();
    }

    public function test_inbox_notices_are_returned_as_json_for_soft_refresh(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));

        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member);

        $this->getJson(route('mobile.data.inbox'))
            ->assertOk()
            ->assertJsonPath('notifications.0.id', $row->getKey())
            ->assertJsonPath('notifications.0.title', $row->data['title'])
            ->assertJsonPath('notifications.0.open_url', route('mobile.inbox.show', $row))
            ->assertJsonPath('notifications.0.opens_on_mobile', true)
            ->assertJsonPath('notifications.0.resolved_url', '/m/bookings/'.$booking->getKey())
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('unread_label', __('Inbox').' ('.trans_choice(':count unread notification|:count unread notifications', 1, ['count' => 1]).')');
    }

    public function test_inbox_refresh_reports_zero_unread_when_every_notice_is_read(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->getJson(route('mobile.data.inbox'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('unread_label', null)
            ->assertJsonPath('notifications', []);
    }
}
