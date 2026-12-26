<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BrandColor;
use App\Filament\Admin\Resources\Teams\Pages\CreateTeam;
use App\Filament\Admin\Resources\Teams\Pages\EditTeam;
use App\Filament\Admin\Resources\Teams\Pages\ListTeams;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Admin\Resources\Users\RelationManagers\MembershipsRelationManager;
use App\Filament\Member\Resources\Bookings\Pages\ListBookings;
use App\Filament\Member\Resources\NewsPosts\Pages\ListNewsPosts as MemberListNewsPosts;
use App\Filament\Member\Widgets\LatestNewsWidget;
use App\Filament\Member\Widgets\ThisWeekWidget;
use App\Filament\Support\Forms\BrandColorSelect;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking as TeamsViewBooking;
use App\Filament\Teams\Resources\Bookings\RelationManagers\AttendeesRelationManager;
use App\Filament\Teams\Resources\Members\Pages\ListMembers;
use App\Filament\Teams\Widgets\ThisWeekWidget as TeamsThisWeekWidget;
use App\Livewire\InviteAttendees;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Tests\TestCase;

final class TeamBrandColorTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_team_without_a_colour_persists_null(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $manager = User::factory()->create();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(CreateTeam::class)
            ->fillForm([
                'name' => 'Archery',
                'mail_from_name' => 'Fox Coverts Archery',
                'manager_id' => $manager->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $team = Team::query()->where('name', 'Archery')->first();

        $this->assertInstanceOf(Team::class, $team);
        $this->assertNull($team->color);
        $this->assertSame(BrandColor::fromSeed('Archery'), $team->brandColor());
        $this->assertStringContainsString('ui-avatars.com/api/', (string) $team->getFilamentAvatarUrl());
        $this->assertStringContainsString('background='.$team->brandColor()->hex(), (string) $team->getFilamentAvatarUrl());
    }

    public function test_editing_a_team_can_lock_and_clear_a_colour(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create([
            'name' => 'Archery',
            'mail_from_name' => 'Fox Coverts Archery',
            'color' => null,
        ]);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(EditTeam::class, ['record' => $team->slug])
            ->assertFormFieldExists('color', function (Select $select): bool {
                $options = $select->getOptions();
                $label = $options[BrandColor::Blue->value] ?? null;

                return $select instanceof BrandColorSelect
                    && is_string($label)
                    && str_contains($label, BrandColor::Blue->getLabel())
                    && str_contains($label, e(Avatars::brandSwatchUrl(BrandColor::Blue, 24)))
                    && str_contains($label, 'class="size-5 rounded"')
                    && ! str_contains($label, '[object Object]');
            })
            ->fillForm([
                'color' => BrandColor::Teal->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(BrandColor::Teal, $team->fresh()->color);

        Livewire::test(EditTeam::class, ['record' => $team->fresh()->slug])
            ->fillForm([
                'color' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($team->fresh()->color);
    }

    public function test_the_admin_teams_list_shows_team_avatars(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create(['name' => 'Archery']);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $html = Livewire::test(ListTeams::class)
            ->assertCanSeeTableRecords([$team])
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_the_admin_users_list_shows_member_avatars(): void
    {
        $admin = User::factory()->systemAdmin()->create([
            'email' => 'admin@example.com',
            'name' => 'Site Admin',
        ]);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $url = Avatars::userUrl($admin);

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$admin])
            ->assertSee(str_replace('&', '&amp;', $url), false);

        $this->assertStringContainsString('gravatar.com/avatar/', $url);
        $this->assertStringContainsString(rawurlencode('https://ui-avatars.com/api/'), $url);
        $this->assertStringContainsString(BrandColor::fromSeed('Site Admin')->hex(), urldecode($url));
    }

    public function test_the_teams_members_list_shows_member_avatars(): void
    {
        $manager = User::factory()->teamManager()->create([
            'email' => 'manager@example.com',
            'name' => 'Team Manager',
        ]);

        Filament::setCurrentPanel('teams');
        $this->actingAs($manager);

        Livewire::test(ListMembers::class)
            ->assertCanSeeTableRecords([$manager])
            ->assertSee(str_replace('&', '&amp;', Avatars::userUrl($manager)), false);
    }

    public function test_the_member_news_team_identity_shows_the_team_mark(): void
    {
        $team = Team::factory()->create([
            'name' => 'Archery',
            'color' => BrandColor::Violet,
        ]);
        $member = User::factory()->teamMember($team)->create();
        NewsPost::factory()->forTeam($team)->published()->create(['title' => 'Wall night']);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $html = Livewire::test(MemberListNewsPosts::class)
            ->assertSuccessful()
            ->assertSee('Wall night')
            ->assertSee('Archery')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_the_dashboard_latest_news_shows_the_team_mark(): void
    {
        $team = Team::factory()->create([
            'name' => 'Archery',
            'color' => BrandColor::Teal,
        ]);
        $member = User::factory()->teamMember($team)->create();
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Camp is on',
            'published_at' => now()->subDay(),
        ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $html = Livewire::test(LatestNewsWidget::class)
            ->assertSee('Latest news')
            ->assertSee('Camp is on')
            ->assertSee('Archery')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_the_dashboard_booking_row_colours_the_team_badge(): void
    {
        Date::setTestNow('2026-11-03 12:00:00');

        $team = Team::factory()->create([
            'name' => 'Archery',
            'color' => BrandColor::Rose,
        ]);
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-11-05 18:00:00',
            'end_at' => '2026-11-05 20:00:00',
        ]);
        $booking->attendees()->attach($member->id, ['status' => BookingAttendeeStatus::Accepted->value]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        Livewire::test(ThisWeekWidget::class)
            ->assertSee('Archery')
            ->assertSeeHtml('--color-600:'.BrandColor::Rose->getColor()[600])
            ->assertDontSee((string) $team->getFilamentAvatarUrl(), false);

        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(TeamsThisWeekWidget::class)
            ->assertDontSeeHtml('--color-600:'.BrandColor::Rose->getColor()[600]);
    }

    public function test_the_member_bookings_list_shows_the_team_mark(): void
    {
        $team = Team::factory()->create([
            'name' => 'Archery',
            'color' => BrandColor::Indigo,
        ]);
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($member->id, ['status' => BookingAttendeeStatus::Accepted->value]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $html = Livewire::test(ListBookings::class)
            ->assertCanSeeTableRecords([$booking])
            ->assertSee('Archery')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->assertDontSeeHtml('fi-ta-team-heading')
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_the_admin_users_list_shows_stacked_team_marks(): void
    {
        $climbing = Team::factory()->create([
            'name' => 'Climbing',
            'color' => BrandColor::Teal,
        ]);
        $archery = Team::factory()->create([
            'name' => 'Archery',
            'color' => BrandColor::Violet,
        ]);
        $admin = User::factory()->systemAdmin()->teamManager($climbing)->teamMember($archery)->create();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $html = Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$admin])
            ->assertSee(str_replace('&', '&amp;', (string) $climbing->getFilamentAvatarUrl()), false)
            ->assertSee(str_replace('&', '&amp;', (string) $archery->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $climbing);
        $this->assertTeamAvatarIsRounded($html, $archery);
    }

    public function test_the_memberships_relation_shows_a_team_avatar(): void
    {
        $team = Team::factory()->create(['name' => 'Archery', 'color' => BrandColor::Sky]);
        $admin = User::factory()->systemAdmin()->teamManager($team)->create();
        $membership = $admin->memberships()->where('team_id', $team->id)->firstOrFail();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $html = Livewire::test(MembershipsRelationManager::class, [
            'ownerRecord' => $admin,
            'pageClass' => ViewUser::class,
        ])
            ->assertCanSeeTableRecords([$membership])
            ->assertSee('Archery')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    private function assertTeamAvatarIsRounded(string $html, Team $team): void
    {
        $src = preg_quote(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), '/');

        $this->assertMatchesRegularExpression(
            '/<img(?=[^>]*src="'.$src.'")(?=[^>]*class="[^"]*rounded-md)[^>]*>/',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<img(?=[^>]*src="'.$src.'")(?=[^>]*fi-circular)[^>]*>/',
            $html,
        );
    }

    public function test_the_guest_list_and_invite_picker_show_person_avatars(): void
    {
        $manager = User::factory()->teamManager()->create(['name' => 'Lead Person', 'email' => 'lead@example.com']);
        $team = $manager->managedTeams()->firstOrFail();
        $member = User::factory()->teamMember($team)->create([
            'name' => 'Accepted Attendee',
            'email' => 'accepted@example.com',
        ]);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'lead_instructor_id' => $manager->id,
        ]);
        $booking->attendees()->attach($manager->id, ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($member->id, ['status' => BookingAttendeeStatus::Accepted->value]);

        Filament::setCurrentPanel('teams');
        $this->actingAs($manager);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => TeamsViewBooking::class,
        ])
            ->assertSee('Accepted Attendee')
            ->assertSee(str_replace('&', '&amp;', Avatars::userUrl($member, 64)), false);

        Livewire::test(InviteAttendees::class, ['booking' => $booking])
            ->assertSee('Accepted Attendee')
            ->assertSee(str_replace('&', '&amp;', Avatars::userUrl($member, 64)), false);
    }
}
