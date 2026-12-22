<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AcceptMerchandiseOrderAction;
use App\Actions\DeleteUserAction;
use App\Actions\PassKeyAction;
use App\Enums\MembershipRole;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\MerchandiseOrders\Pages\ViewMerchandiseOrder;
use App\Filament\Teams\Resources\NewsPosts\Pages\ViewNewsPost;
use App\Filament\Teams\Resources\Tasks\Pages\ViewTask;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\Key;
use App\Models\Lock;
use App\Models\MerchandiseOrder;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\AttendanceRecordedNotification;
use App\Notifications\BookingHeldNotification;
use App\Notifications\CommentNotification;
use App\Notifications\EmailBouncedNotification;
use App\Notifications\KeyHolderLeavingNotification;
use App\Notifications\LastManagerLeavingNotification;
use App\Notifications\LeadNeededNotification;
use App\Notifications\MerchandiseOrderAcceptedNotification;
use App\Notifications\MerchandiseOrderDeclinedNotification;
use App\Notifications\MerchandiseOrderSubmittedNotification;
use App\Notifications\NewsPublishedNotification;
use App\Notifications\TaskHeldNotification;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

final class InboxClearOnActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewing_a_booking_marks_attention_notices_read_but_not_lead_needed(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $booking = Booking::factory()->create(['team_id' => $team->id]);
        $comment = Comment::factory()->forBooking($booking)->create();

        $manager->notify(new AttendanceRecordedNotification($booking, $manager));
        $manager->notify(new BookingHeldNotification($booking, 'Held update'));
        $manager->notify(new CommentNotification($comment));
        $manager->notify(new LeadNeededNotification($booking, null));

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()]);

        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', AttendanceRecordedNotification::class)->first()?->read_at);
        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', BookingHeldNotification::class)->first()?->read_at);
        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', CommentNotification::class)->first()?->read_at);
        $this->assertNull($manager->notifications()->where('type', LeadNeededNotification::class)->first()?->read_at);
    }

    public function test_viewing_a_task_marks_held_and_comment_notices_read(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $comment = Comment::factory()->forTask($task)->create();

        $manager->notify(new TaskHeldNotification($task, 'Held task'));
        $manager->notify(new CommentNotification($comment));

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSuccessful();

        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', TaskHeldNotification::class)->first()?->read_at);
        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', CommentNotification::class)->first()?->read_at);
    }

    public function test_viewing_news_still_marks_the_published_notice_read(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $post = NewsPost::factory()->forTeam($team)->published()->create();

        $member->notify(new NewsPublishedNotification($post));

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug]);

        $this->assertInstanceOf(Carbon::class, $member->notifications()->where('type', NewsPublishedNotification::class)->first()?->read_at);
    }

    public function test_viewing_a_merchandise_order_marks_outcome_notices_read_but_not_submitted(): void
    {
        $team = Team::factory()->withShop()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $order = MerchandiseOrder::factory()->for($team)->for($member)->withLine()->create();
        $approved = MerchandiseOrder::factory()->for($team)->for($member)->accepted()->withLine()->create();
        $rejected = MerchandiseOrder::factory()->for($team)->for($member)->declined()->withLine()->create();

        $manager->notify(new MerchandiseOrderSubmittedNotification($order));
        $member->notify(new MerchandiseOrderAcceptedNotification($approved));
        $member->notify(new MerchandiseOrderDeclinedNotification($rejected));

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewMerchandiseOrder::class, ['record' => $order->getKey()])
            ->assertSuccessful();

        $this->assertNull($manager->notifications()->where('type', MerchandiseOrderSubmittedNotification::class)->first()?->read_at);

        $this->actingAs($member);

        Livewire::test(ViewMerchandiseOrder::class, ['record' => $approved->getKey()])
            ->assertSuccessful();
        Livewire::test(ViewMerchandiseOrder::class, ['record' => $rejected->getKey()])
            ->assertSuccessful();

        $this->assertInstanceOf(Carbon::class, $member->notifications()->where('type', MerchandiseOrderAcceptedNotification::class)->first()?->read_at);
        $this->assertInstanceOf(Carbon::class, $member->notifications()->where('type', MerchandiseOrderDeclinedNotification::class)->first()?->read_at);
    }

    public function test_approving_a_merchandise_order_marks_submitted_notices_read(): void
    {
        Mail::fake();

        $team = Team::factory()->withShop()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $order = MerchandiseOrder::factory()->for($team)->for($member)->withLine()->create();

        $manager->notify(new MerchandiseOrderSubmittedNotification($order));

        resolve(AcceptMerchandiseOrderAction::class)($order, $manager, null, 'treasurer@example.test');

        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', MerchandiseOrderSubmittedNotification::class)->first()?->read_at);
    }

    public function test_updating_a_bounced_members_email_marks_bounce_inbox_rows_read(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember($manager->managedTeams()->firstOrFail())->create([
            'email' => 'old@example.com',
            'email_bounced_at' => now(),
            'email_bounce_category' => 'recipient',
        ]);

        $manager->notify(new EmailBouncedNotification($member));

        $this->assertSame(1, $manager->unreadNotifications()->where('type', EmailBouncedNotification::class)->count());

        $member->forceFill(['email' => 'new@example.com'])->save();

        $this->assertNull($member->fresh()->email_bounced_at);
        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', EmailBouncedNotification::class)->first()?->read_at);
    }

    public function test_reassigning_keys_from_a_deleted_holder_marks_leaving_notices_read(): void
    {
        [$team, $lock] = $this->teamWithLock();
        $manager = User::factory()->teamManager($team)->create();
        $holder = User::factory()->teamMember($team)->create();
        $ring = Key::factory()->unlocks($lock)->heldBy($holder)->create();

        resolve(DeleteUserAction::class)->delete($holder, $holder, 'password');

        $this->assertSame(1, $manager->unreadNotifications()->where('type', KeyHolderLeavingNotification::class)->count());

        (new PassKeyAction)($manager, $ring->fresh(), null);

        $this->assertNull($ring->fresh()->holder_id);
        $this->assertInstanceOf(Carbon::class, $manager->notifications()->where('type', KeyHolderLeavingNotification::class)->first()?->read_at);
    }

    public function test_partial_key_reassignment_leaves_holder_leaving_notice_unread(): void
    {
        [$team, $lock] = $this->teamWithLock();
        $manager = User::factory()->teamManager($team)->create();
        $holder = User::factory()->teamMember($team)->create();
        $first = Key::factory()->unlocks($lock)->heldBy($holder)->create(['name' => 'First']);
        $second = Key::factory()->unlocks($lock)->heldBy($holder)->create(['name' => 'Second']);

        resolve(DeleteUserAction::class)->delete($holder, $holder, 'password');

        $this->assertSame(1, $manager->unreadNotifications()->where('type', KeyHolderLeavingNotification::class)->count());

        (new PassKeyAction)($manager, $first->fresh(), null);

        $this->assertNull($manager->notifications()->where('type', KeyHolderLeavingNotification::class)->first()?->read_at);

        (new PassKeyAction)($manager, $second->fresh(), null);

        $this->assertNotNull($manager->notifications()->where('type', KeyHolderLeavingNotification::class)->first()?->read_at);
    }

    /**
     * @return array{0: Team, 1: Lock}
     */
    private function teamWithLock(): array
    {
        $team = Team::factory()->create();
        $activity = Activity::factory()->create();
        $venue = Venue::factory()->create();
        $team->activities()->sync([$activity->id]);
        $team->venues()->sync([$venue->id]);

        $lock = Lock::factory()
            ->requiredFor($activity, $venue)
            ->create();

        return [$team, $lock];
    }

    public function test_appointing_a_manager_marks_last_manager_leaving_notices_read(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $replacement = User::factory()->teamMember($team)->create();

        resolve(DeleteUserAction::class)->delete($manager, $manager, 'password');

        $this->assertSame(1, $admin->unreadNotifications()->where('type', LastManagerLeavingNotification::class)->count());

        $team->grant($replacement, MembershipRole::Manager);

        $this->assertInstanceOf(Carbon::class, $admin->notifications()->where('type', LastManagerLeavingNotification::class)->first()?->read_at);
    }
}
