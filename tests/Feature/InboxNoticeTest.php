<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Filament\Member\Resources\Inbox\Pages\ListNotifications;
use App\Filament\Member\Resources\Inbox\Pages\ViewNotification;
use App\Livewire\NotificationCentre;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\InboxNotification;
use App\Models\Key;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\User;
use App\Notifications\BookingSessionReminderNotification;
use App\Notifications\CommentNotification;
use App\Notifications\KeyPassedToNotification;
use App\Notifications\NewsPublishedNotification;
use App\Notifications\TaskInvitationNotification;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

final class InboxNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_coming_up_notice_shows_the_session_date_and_time_between_the_title_and_the_help_sentence(): void
    {
        $member = User::factory()->create();
        $booking = Booking::factory()->create([
            'start_at' => '2026-10-24 10:30:00',
            'end_at' => '2026-10-24 12:30:00',
            'timezone' => 'Europe/London',
        ]);
        $when = 'Sat 24 Oct 2026, 11:30 to 13:30 (2 hours)';

        $this->actingAs($member);
        $member->notify(new BookingSessionReminderNotification($booking));
        $row = $member->notifications()->first();

        $this->assertInstanceOf(InboxNotification::class, $row);
        $this->assertSame($when, $row->data['context']);
        $this->assertSame(__('You said you can help with this booking. It is coming up soon.'), $row->data['body']);

        Filament::setCurrentPanel('member');

        $panel = Livewire::test(NotificationCentre::class)
            ->assertSee('Coming up:')
            ->assertSee($when)
            ->assertSee('You said you can help with this booking. It is coming up soon.');

        $this->assertWhenSitsBetweenTitleAndBody($panel->html(), $when);

        Livewire::test(ListNotifications::class)
            ->assertSee('Coming up:')
            ->assertSee($when)
            ->assertSee('You said you can help with this booking. It is coming up soon.');
    }

    public function test_a_coming_up_notice_stored_without_a_date_still_shows_the_session_date(): void
    {
        $member = User::factory()->create();
        $booking = Booking::factory()->create([
            'start_at' => '2026-10-24 10:30:00',
            'end_at' => '2026-10-24 12:30:00',
            'timezone' => 'Europe/London',
        ]);
        $when = 'Sat 24 Oct 2026, 11:30 to 13:30 (2 hours)';

        $this->actingAs($member);
        $member->notify(new BookingSessionReminderNotification($booking));
        $row = $member->notifications()->first();
        $data = $row->data;
        unset($data['context']);
        $row->forceFill(['data' => $data])->save();

        Filament::setCurrentPanel('member');

        Livewire::test(NotificationCentre::class)
            ->assertSee($when)
            ->assertSee('You said you can help with this booking. It is coming up soon.');
    }

    public function test_deleting_a_booking_removes_notices_about_it_and_leaves_other_bookings(): void
    {
        $member = User::factory()->create();
        $booking = Booking::factory()->create();
        $other = Booking::factory()->create();
        $comment = Comment::factory()->create([
            'commentable_type' => Booking::class,
            'commentable_id' => $booking->id,
            'author_id' => User::factory()->create()->id,
        ]);

        $member->notify(new CommentNotification($comment));
        $member->notify(new BookingSessionReminderNotification($booking));
        $member->notify(new BookingSessionReminderNotification($other));

        $booking->delete();

        $this->assertSame(1, $member->notifications()->count());
        $this->assertSame((string) $other->id, (string) $member->notifications()->first()->subjectId());
    }

    public function test_deleting_a_task_removes_its_notice(): void
    {
        $member = User::factory()->create();
        $task = Task::factory()->create();
        $member->notify(new TaskInvitationNotification($task));

        $task->delete();

        $this->assertSame(0, $member->notifications()->count());
    }

    public function test_removing_a_comment_completely_removes_its_notice(): void
    {
        [$member, $booking, $comment] = $this->commentNotice();

        $comment->forceDelete();

        $this->assertModelExists($booking);
        $this->assertSame(0, $member->notifications()->count());
    }

    public function test_soft_deleting_a_comment_keeps_its_notice_and_still_opens_the_booking(): void
    {
        [$member, , $comment, $row] = $this->commentNotice();

        $comment->delete();

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $this->get(InboxResource::getUrl('view', ['record' => $row], panel: 'member'))
            ->assertRedirect($row->data['url']);

        $this->assertInstanceOf(Carbon::class, $row->fresh()->read_at);
    }

    public function test_deleting_a_news_post_removes_its_notice(): void
    {
        $reader = User::factory()->create();
        $post = NewsPost::factory()->create();
        $reader->notify(new NewsPublishedNotification($post));

        $post->delete();

        $this->assertSame(0, $reader->notifications()->count());
    }

    public function test_deleting_a_key_removes_an_older_notice_that_did_not_store_the_key_as_its_subject(): void
    {
        $holder = User::factory()->create();
        $key = Key::factory()->create();
        $holder->notify(new KeyPassedToNotification($key, null));
        $row = $holder->notifications()->first();
        $data = $row->data;
        unset($data['subject_type'], $data['subject_id']);
        $row->forceFill(['data' => $data])->save();

        $key->delete();

        $this->assertModelMissing($row);
    }

    public function test_the_notification_panel_drops_a_notice_whose_booking_was_already_removed(): void
    {
        [$member, $booking, , $row] = $this->commentNotice();
        $title = $row->title();

        Booking::withoutEvents(fn () => $booking->delete());

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        Livewire::test(NotificationCentre::class)
            ->assertDontSee($title);

        $this->assertModelMissing($row);
    }

    public function test_opening_a_notice_for_a_removed_booking_clears_it_instead_of_following_the_old_link(): void
    {
        [$member, $booking, , $row] = $this->commentNotice();
        $staleUrl = $row->data['url'];

        Booking::withoutEvents(fn () => $booking->delete());

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        Livewire::test(ViewNotification::class, ['record' => $row->id])
            ->assertNotified(__('No longer available'))
            ->assertRedirect(InboxResource::getUrl(panel: 'member'));

        $this->assertModelMissing($row);
        $this->assertNotSame(InboxResource::getUrl(panel: 'member'), $staleUrl);
    }

    /**
     * @return array{0: User, 1: Booking, 2: Comment, 3: InboxNotification}
     */
    private function commentNotice(): array
    {
        $member = User::factory()->create();
        $booking = Booking::factory()->create();
        $comment = Comment::factory()->create([
            'commentable_type' => Booking::class,
            'commentable_id' => $booking->id,
            'author_id' => User::factory()->create()->id,
            'body' => 'I will be there!',
        ]);
        $member->notify(new CommentNotification($comment));
        $row = $member->notifications()->first();
        $this->assertInstanceOf(InboxNotification::class, $row);

        return [$member, $booking, $comment, $row];
    }

    private function assertWhenSitsBetweenTitleAndBody(string $html, string $when): void
    {
        $titleAt = strpos($html, 'Coming up:');
        $whenAt = strpos($html, $when);
        $bodyAt = strpos($html, 'You said you can help with this booking. It is coming up soon.');

        $this->assertNotFalse($titleAt);
        $this->assertNotFalse($whenAt);
        $this->assertNotFalse($bodyAt);
        $this->assertLessThan($whenAt, $titleAt);
        $this->assertLessThan($bodyAt, $whenAt);
    }
}
