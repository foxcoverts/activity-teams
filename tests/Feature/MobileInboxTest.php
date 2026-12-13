<?php

namespace Tests\Feature;

use App\Filament\Member\Pages\NotificationSettings;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\User;
use App\Notifications\BookingInvitationNotification;
use App\Notifications\NewsPublishedNotification;
use App\Support\Mobile\StickyFullSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_lists_notices_and_links_settings_on_full_site(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));

        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member);

        $this->get(route('mobile.inbox'))
            ->assertOk()
            ->assertSee($row->data['title'], false)
            ->assertSee(route('mobile.inbox.show', $row), false)
            ->assertSee('data-mobile-ptr-mode="inbox"', false)
            ->assertSee('data-mobile-inbox-url="'.route('mobile.data.inbox').'"', false)
            ->assertSee(NotificationSettings::getUrl(panel: 'member'), false)
            ->assertSee(__('Notification settings'), false);
    }

    public function test_opening_a_booking_invite_marks_it_read_and_lands_on_mobile_booking(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));

        $row = $member->notifications()->firstOrFail();
        $this->assertNull($row->read_at);

        $this->actingAs($member);

        $this->get(route('mobile.inbox.show', $row))
            ->assertRedirect(route('mobile.booking', $booking));

        $row->refresh();
        $this->assertNotNull($row->read_at);
        $this->assertNotNull($row->digest_notified_at);
        $this->assertFalse(StickyFullSite::enabled());
    }

    public function test_opening_an_unmapped_notice_exits_to_full_site_with_sticky(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $post = NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Mobile inbox news exit',
        ]);
        $member->notify(new NewsPublishedNotification($post));

        $row = $member->notifications()->firstOrFail();
        $destination = $row->destinationUrl();
        $this->assertNotNull($destination);
        $this->assertStringNotContainsString('/m/', $destination);

        $this->actingAs($member);

        $this->get(route('mobile.inbox.show', $row))
            ->assertRedirect($destination);

        $this->assertTrue(StickyFullSite::enabled());
        $this->assertNotNull($row->fresh()->read_at);
    }

    public function test_another_members_notice_is_not_found(): void
    {
        $owner = User::factory()->teamMember()->create();
        $outsider = User::factory()->teamMember()->create();
        $team = $owner->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $owner->notify(new BookingInvitationNotification($booking));

        $row = $owner->notifications()->firstOrFail();

        $this->actingAs($outsider);

        $this->get(route('mobile.inbox.show', $row))
            ->assertNotFound();
    }

    public function test_empty_inbox_shows_full_site_escape(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->get(route('mobile.inbox'))
            ->assertOk()
            ->assertSee(__('Nothing in your inbox right now.'), false)
            ->assertSee(__('Open on full site'), false);
    }
}
