<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\InboxReadState;
use App\Enums\MailGroup;
use App\Enums\TentativeTriage;
use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Filament\Member\Resources\Inbox\Pages\ListNotifications;
use App\Filament\Navigation\CrossPanelLinks;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Livewire\NotificationCentre;
use App\Mail\LeadNeededMail;
use App\Models\Booking;
use App\Models\InboxNotification;
use App\Models\NewsPost;
use App\Models\User;
use App\Notifications\LeadNeededNotification;
use App\Notifications\ManagerAttentionNudgeNotification;
use App\Notifications\NewsPublishedNotification;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

final class InboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_inbox_lists_a_lead_needed_sentence_and_opening_it_marks_it_read(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create([
            'team_id' => $manager->managedTeams()->first()->id,
        ]);
        $manager->notify(new LeadNeededNotification($booking, null));
        $row = $manager->notifications()->first();

        $this->assertStringContainsString($booking->activity->name, $row->data['title']);
        $this->assertStringStartsWith('Lead needed for ', $row->data['title']);
        $this->assertStringNotContainsString('Hello', $row->data['title']);
        $this->assertStringContainsString((string) $booking->id, (string) $row->data['url']);

        $mail = (new LeadNeededMail($booking, null))->render();
        $this->assertStringContainsString($booking->activity->name, $mail);
        $this->assertNotSame($row->data['title'], trim(strip_tags($mail)));

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        $this->assertSame(1, InboxResource::unreadCount());

        Livewire::test(ListNotifications::class)
            ->assertSee($row->data['title'])
            ->assertSee(__('Select notifications to mark them read or remove them.'))
            ->assertSeeHtml('font-bold')
            ->assertCanSeeTableRecords([$row])
            ->assertSet('tableRecordsPerPage', 25);
        $this->assertInstanceOf(InboxNotification::class, $row);

        $this->assertNull($row->fresh()->read_at);

        $manager->notify(new LeadNeededNotification($booking, null));
        $second = $manager->notifications()->whereNull('read_at')->first();
        $link = InboxResource::getUrl('view', ['record' => $second], panel: 'member');

        Livewire::test(ListNotifications::class)
            ->assertSuccessful()
            ->assertSee($second->data['title'])
            ->assertSeeHtml('href="'.e($link).'"');
        $this->assertInstanceOf(InboxNotification::class, $second);

        $this->assertNull($second->fresh()->read_at);

        $this->get($link)
            ->assertRedirect($second->data['url']);

        $second = $second->fresh();
        $this->assertInstanceOf(Carbon::class, $second->read_at);
        $this->assertInstanceOf(Carbon::class, $second->digest_notified_at);
    }

    public function test_the_top_bar_shows_a_notification_bell_panel(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create([
            'team_id' => $manager->managedTeams()->first()->id,
        ]);
        $manager->notify(new LeadNeededNotification($booking, null));

        Filament::setCurrentPanel('teams');
        $this->actingAs($manager);

        $inboxUrl = InboxResource::getUrl(panel: 'member');

        Livewire::test(NotificationCentre::class)
            ->assertSeeHtml('aria-label="'.e('1 unread notification').'"')
            ->assertSeeHtml('fi-inbox-bell-unread')
            ->assertSeeHtml('fi-color-primary')
            ->assertSeeHtml('href="'.e($inboxUrl).'"')
            ->assertSee('1')
            ->dispatch('tours-open-notifications')
            ->assertSet('open', true)
            ->assertSee('Lead needed for ')
            ->assertSee($inboxUrl);

        $manager->unreadNotifications()->first()->markReadForDelivery();

        Livewire::test(NotificationCentre::class)
            ->assertSeeHtml('aria-label="'.e('Notifications').'"')
            ->assertDontSeeHtml('aria-label="'.e('1 unread notification').'"')
            ->assertDontSeeHtml('fi-inbox-bell-unread')
            ->assertSet('tab', 'all')
            ->call('toggle')
            ->assertSee('Lead needed for ')
            ->call('setTab', 'unread')
            ->assertSee(__('No unread notifications'));
    }

    public function test_panel_group_filter_combines_with_unread_and_clears_from_the_toolbar(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $booking = Booking::factory()->create(['team_id' => $team->id]);
        $attentionBooking = Booking::factory()->create(['team_id' => $team->id]);

        $manager->notify(new LeadNeededNotification($booking, null));
        $manager->notify(new ManagerAttentionNudgeNotification(
            $attentionBooking,
            TentativeTriage::Unstaffed,
            $team,
        ));
        $manager->notifications()
            ->where('type', ManagerAttentionNudgeNotification::class)
            ->first()
            ->markReadForDelivery();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(NotificationCentre::class)
            ->call('toggle')
            ->assertSee('Lead needed for ')
            ->assertSee(__('Unstaffed'))
            ->call('setGroup', MailGroup::Manager->value)
            ->assertSeeHtml('wire:click="clearGroup"')
            ->assertSee(__('Unstaffed'))
            ->assertDontSee('Lead needed for ')
            ->call('setTab', 'unread')
            ->assertSee(__('No unread :filter notifications', ['filter' => __('Manager')]))
            ->call('setGroup', MailGroup::Bookings->value)
            ->assertSee('Lead needed for ')
            ->call('clearGroup')
            ->assertSet('group', 'all')
            ->assertSee('Lead needed for ')
            ->assertDontSee(__('Unstaffed'));
    }

    public function test_backfill_restores_group_icon_and_actor_on_legacy_inbox_rows(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->first();
        $post = NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Legacy news for filter',
            'author_id' => $member->id,
        ]);

        $member->notify(new NewsPublishedNotification($post));
        $row = $member->notifications()->first();
        $this->assertInstanceOf(InboxNotification::class, $row);

        $data = $row->data;
        unset($data['group'], $data['icon'], $data['actions'], $data['actor_id'], $data['team_id']);
        $row->forceFill([
            'data' => $data,
            'team_id' => null,
        ])->save();

        $migration = require base_path('database/migrations/2026_12_05_221048_backfill_inbox_notification_payload_fields.php');
        $migration->up();

        $row->refresh();
        $this->assertSame(MailGroup::News->value, $row->data['group'] ?? null);
        $this->assertSame(MailGroup::News->getIcon()->value, $row->data['icon'] ?? null);
        $this->assertSame([], $row->data['actions'] ?? null);
        $this->assertSame((string) $member->id, $row->data['actor_id'] ?? null);
        $this->assertSame((string) $team->id, $row->data['team_id'] ?? null);
        $this->assertSame((string) $team->id, (string) $row->team_id);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        Livewire::test(NotificationCentre::class)
            ->call('toggle')
            ->assertSee('Legacy news for filter')
            ->call('setGroup', MailGroup::News->value)
            ->assertSee('Legacy news for filter')
            ->assertSeeHtml('wire:click="clearGroup"');
    }

    public function test_tapping_the_notice_icon_marks_it_read(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create([
            'team_id' => $manager->managedTeams()->first()->id,
        ]);
        $manager->notify(new LeadNeededNotification($booking, null));
        $row = $manager->notifications()->first();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(NotificationCentre::class)
            ->call('toggle')
            ->assertSeeHtml('aria-label="'.e(__('Mark read')).'"')
            ->assertDontSeeHtml('>'.e(__('Mark read')).'</')
            ->call('markRead', $row->id);
        $this->assertInstanceOf(InboxNotification::class, $row);

        $this->assertInstanceOf(Carbon::class, $row->fresh()->read_at);

        Livewire::test(ListNotifications::class)
            ->assertSuccessful();

        $manager->notify(new LeadNeededNotification($booking, null));
        $again = $manager->notifications()->whereNull('read_at')->first();

        Livewire::test(ListNotifications::class)
            ->call('markRead', $again->id);
        $this->assertInstanceOf(InboxNotification::class, $again);

        $this->assertInstanceOf(Carbon::class, $again->fresh()->read_at);
    }

    public function test_the_inbox_when_column_shows_how_long_ago_with_a_datetime_tooltip(): void
    {
        $this->travelTo('2026-11-01 17:32:00');

        $manager = User::factory()->teamManager()->create(['timezone' => 'Europe/London']);
        $booking = Booking::factory()->create([
            'team_id' => $manager->managedTeams()->first()->id,
        ]);
        $manager->notify(new LeadNeededNotification($booking, null));
        $row = $manager->notifications()->first();
        $this->assertInstanceOf(InboxNotification::class, $row);
        $row->forceFill(['created_at' => '2026-11-01 15:32:00'])->save();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(ListNotifications::class)
            ->assertSee('2 hours ago')
            ->assertSee('1 Nov 2026, 15:32');
    }

    public function test_sorting_by_when_puts_the_newest_notification_first(): void
    {
        $manager = User::factory()->teamManager()->create();
        $teamId = $manager->managedTeams()->first()->id;
        $firstBooking = Booking::factory()->create(['team_id' => $teamId]);
        $secondBooking = Booking::factory()->create(['team_id' => $teamId]);

        $manager->notify(new LeadNeededNotification($firstBooking, null));
        $older = $manager->notifications()->first();
        $this->assertInstanceOf(InboxNotification::class, $older);
        $older->forceFill(['created_at' => now()->subDay()])->save();

        $manager->notify(new LeadNeededNotification($secondBooking, null));
        $newer = $manager->notifications()->whereKeyNot($older->id)->first();
        $this->assertInstanceOf(InboxNotification::class, $newer);
        $newer->markReadForDelivery();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        // Default sort: unread first, then newest. The read row stays below the unread one.
        Livewire::test(ListNotifications::class)
            ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
            ->assertSeeHtml('font-bold')
            ->assertSeeHtml('inbox-notification--read');
    }

    public function test_inbox_group_filter_only_offers_released_groups_and_filters_notification_data(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create(['team_id' => $manager->managedTeams()->firstOrFail()->id]);
        $manager->notify(new LeadNeededNotification($booking, null));
        $notice = $manager->notifications()->firstOrFail();
        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(ListNotifications::class)
            ->assertTableFilterExists('group', function (EnumSelectFilter $filter): bool {
                $options = $filter->getFormField()->getOptions();

                return ! isset($options[MailGroup::Account->value])
                    && str_contains($this->optionLabel($options, MailGroup::Bookings->value), '<svg');
            })
            ->filterTable('group', MailGroup::Bookings)
            ->assertCanSeeTableRecords([$notice])
            ->filterTable('group', MailGroup::News)
            ->assertCanNotSeeTableRecords([$notice]);
    }

    public function test_filtering_shows_only_unread_or_only_read_notifications(): void
    {
        $manager = User::factory()->teamManager()->create();
        $teamId = $manager->managedTeams()->first()->id;
        $firstBooking = Booking::factory()->create(['team_id' => $teamId]);
        $secondBooking = Booking::factory()->create(['team_id' => $teamId]);
        $manager->notify(new LeadNeededNotification($firstBooking, null));
        $unread = $manager->notifications()->first();
        $manager->notify(new LeadNeededNotification($secondBooking, null));
        $read = $manager->notifications()->whereKeyNot($unread->id)->first();
        $this->assertInstanceOf(InboxNotification::class, $read);
        $read->markReadForDelivery();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(ListNotifications::class)
            ->assertCanSeeTableRecords([$unread, $read])
            ->assertSee('Mark all read')
            ->assertSeeHtml('actions.markAllRead')
            ->assertTableFilterExists('read_state', function (EnumSelectFilter $filter): bool {
                $options = $filter->getFormField()->getOptions();

                return array_keys($options) === ['unread', 'read']
                    && str_contains($this->optionLabel($options, 'unread'), '<svg')
                    && str_contains($this->optionLabel($options, 'read'), '<svg');
            })
            ->filterTable('read_state', InboxReadState::Unread)
            ->assertCanSeeTableRecords([$unread])
            ->assertCanNotSeeTableRecords([$read])
            ->assertActionVisible(TestAction::make('markAllRead')->table())
            ->filterTable('read_state', InboxReadState::Read)
            ->assertCanSeeTableRecords([$read])
            ->assertCanNotSeeTableRecords([$unread])
            ->assertActionHidden(TestAction::make('markAllRead')->table())
            ->assertDontSee('Mark all read')
            ->resetTableFilters()
            ->assertActionVisible(TestAction::make('markAllRead')->table())
            ->assertSee('Mark all read');
    }

    public function test_marking_selected_notifications_read_leaves_the_others_unread(): void
    {
        $manager = User::factory()->teamManager()->create();
        $teamId = $manager->managedTeams()->first()->id;
        $firstBooking = Booking::factory()->create(['team_id' => $teamId]);
        $secondBooking = Booking::factory()->create(['team_id' => $teamId]);
        $manager->notify(new LeadNeededNotification($firstBooking, null));
        $manager->notify(new LeadNeededNotification($secondBooking, null));

        $selected = $manager->notifications()->oldest()->first();
        $other = $manager->notifications()->whereKeyNot($selected->id)->first();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(ListNotifications::class)
            ->selectTableRecords([$selected])
            ->callAction(TestAction::make('markSelectedRead')->table()->bulk())
            ->assertDispatched('refresh-sidebar')
            ->assertDispatched('refresh-topbar');
        $this->assertInstanceOf(InboxNotification::class, $selected);

        $this->assertInstanceOf(Carbon::class, $selected->fresh()->read_at);
        $this->assertInstanceOf(Carbon::class, $selected->fresh()->digest_notified_at);
        $this->assertInstanceOf(InboxNotification::class, $other);
        $this->assertNull($other->fresh()->read_at);
    }

    public function test_deleting_selected_notifications_removes_only_those_rows(): void
    {
        $manager = User::factory()->teamManager()->create();
        $teamId = $manager->managedTeams()->first()->id;
        $firstBooking = Booking::factory()->create(['team_id' => $teamId]);
        $secondBooking = Booking::factory()->create(['team_id' => $teamId]);
        $manager->notify(new LeadNeededNotification($firstBooking, null));
        $manager->notify(new LeadNeededNotification($secondBooking, null));

        $selected = $manager->notifications()->oldest()->first();
        $other = $manager->notifications()->whereKeyNot($selected->id)->first();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(ListNotifications::class)
            ->selectTableRecords([$selected])
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertModelMissing($selected);
        $this->assertModelExists($other);
    }

    public function test_mark_all_read_marks_every_notification_when_none_are_selected(): void
    {
        $manager = User::factory()->teamManager()->create();
        $teamId = $manager->managedTeams()->first()->id;
        $firstBooking = Booking::factory()->create(['team_id' => $teamId]);
        $secondBooking = Booking::factory()->create(['team_id' => $teamId]);
        $manager->notify(new LeadNeededNotification($firstBooking, null));
        $manager->notify(new LeadNeededNotification($secondBooking, null));

        $rows = $manager->notifications()->get();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        Livewire::test(ListNotifications::class)
            ->callAction(TestAction::make('markAllRead')->table())
            ->assertDispatched('refresh-sidebar')
            ->assertDispatched('refresh-topbar')
            ->assertActionHidden(TestAction::make('markAllRead')->table());

        foreach ($rows as $row) {
            $this->assertInstanceOf(Carbon::class, $row->fresh()->read_at);
            $this->assertInstanceOf(Carbon::class, $row->fresh()->digest_notified_at);
        }
    }

    public function test_another_person_does_not_see_the_inbox_row(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create([
            'team_id' => $manager->managedTeams()->first()->id,
        ]);
        $manager->notify(new LeadNeededNotification($booking, null));
        $row = $manager->notifications()->first();
        $other = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($other);

        Livewire::test(ListNotifications::class)
            ->assertCanNotSeeTableRecords([$row]);
    }

    public function test_another_person_cannot_open_an_inbox_notification(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create([
            'team_id' => $manager->managedTeams()->first()->id,
        ]);
        $manager->notify(new LeadNeededNotification($booking, null));
        $row = $manager->notifications()->first();
        $other = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($other);

        $this->get(InboxResource::getUrl('view', ['record' => $row], panel: 'member'))
            ->assertNotFound();
        $this->assertInstanceOf(InboxNotification::class, $row);

        $this->assertNull($row->fresh()->read_at);
    }

    public function test_cross_panel_inbox_link_reuses_unread_badge(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create([
            'team_id' => $manager->managedTeams()->first()->id,
        ]);
        $manager->notify(new LeadNeededNotification($booking, null));
        $this->actingAs($manager);

        $this->assertSame('1', InboxResource::getNavigationBadge());
        $this->assertSame(InboxResource::getNavigationBadge(), CrossPanelLinks::inbox()->getBadge());
    }
}
