<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AssignTaskAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Notifications\CommentNotification;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileBookingCommentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_attendee_sees_the_thread_and_can_post_a_comment(): void
    {
        [$manager, $member, $booking] = $this->party();
        Comment::factory()->forBooking($booking)->create([
            'author_id' => $manager->id,
            'body' => 'Bring helmets.',
        ]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-comments')
            ->assertSeeHtml(__('Comments (1), latest from :name', ['name' => $manager->name]))
            ->assertSeeHtml('group-open/comments:block">'.__('Comments (1)').'</span>')
            ->assertSeeHtml('Bring helmets.')
            ->assertSeeHtml(__('Add a comment…'))
            ->assertDontSeeHtml('data-mobile-comments open');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.comments.can_post', true)
            ->assertJsonPath('booking.comments.summary_short', __('Comments (1)'))
            ->assertJsonPath('booking.comments.page_url', route('mobile.booking', $booking))
            ->assertJsonPath('booking.comments.items.0.body', 'Bring helmets.')
            ->assertJsonPath('booking.comments.items.0.is_manager', true)
            ->assertJsonMissingPath('booking.comments.items.0.email');

        $response = $this->post(route('mobile.booking.comments.store', $booking), [
            'body' => 'On my way.',
        ]);

        $posted = Comment::query()
            ->where('commentable_id', $booking->id)
            ->where('author_id', $member->id)
            ->where('body', 'On my way.')
            ->firstOrFail();

        $response
            ->assertRedirect(route('mobile.booking', $booking).'#comment-'.$posted->id)
            ->assertSessionHas('status', __('Comment posted.'));

        $this->assertDatabaseHas('comments', [
            'commentable_id' => $booking->id,
            'author_id' => $member->id,
            'body' => 'On my way.',
        ]);
    }

    public function test_the_thread_marks_lead_and_never_shows_an_email(): void
    {
        [$manager, $member, $booking] = $this->party();
        $booking->forceFill(['lead_instructor_id' => $member->id])->saveQuietly();
        Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Lead note',
        ]);

        $this->actingAs($manager);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml(__('Lead'))
            ->assertSeeHtml('Lead note')
            ->assertDontSeeHtml($member->email);
    }

    public function test_an_upcoming_booking_with_no_comments_still_offers_the_composer(): void
    {
        [, $member, $booking] = $this->party();

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-comments')
            ->assertSeeHtml(__('Comments'))
            ->assertSeeHtml(__('Add a comment…'))
            ->assertDontSeeHtml('data-mobile-comments open');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.comments.can_post', true)
            ->assertJsonPath('booking.comments.items', []);
    }

    public function test_a_past_booking_with_comments_is_read_only_and_an_empty_closed_booking_hides_the_section(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $member = User::factory()->create();
        $team->grant($member, MembershipRole::Member);
        $past = Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'start_at' => now()->subDays(3),
            'end_at' => now()->subDays(3)->addHours(2),
        ]);
        $empty = Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'start_at' => now()->subDays(4),
            'end_at' => now()->subDays(4)->addHours(2),
        ]);
        $past->attendees()->attach($member->id, ['status' => BookingAttendeeStatus::Accepted->value]);
        $empty->attendees()->attach($member->id, ['status' => BookingAttendeeStatus::Accepted->value]);
        Comment::factory()->forBooking($past)->create([
            'author_id' => $member->id,
            'body' => 'We left the mats out.',
        ]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $past))
            ->assertOk()
            ->assertSeeHtml('We left the mats out.')
            ->assertDontSeeHtml(__('Add a comment…'));

        $this->post(route('mobile.booking.comments.store', $past), [
            'body' => 'Too late',
        ])->assertForbidden();

        $this->getJson(route('mobile.data.booking', $empty))
            ->assertOk()
            ->assertJsonPath('booking.comments', null);

        $this->get(route('mobile.booking', $empty))
            ->assertOk()
            ->assertDontSeeHtml('data-mobile-comments');
    }

    public function test_a_comment_query_opens_the_section_and_hides_older_rows(): void
    {
        [$manager, $member, $booking] = $this->party();
        Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Oldest note',
            'created_at' => now()->subMinutes(3),
        ]);
        $target = Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Linked note',
            'created_at' => now()->subMinutes(2),
        ]);
        Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Newest note',
            'created_at' => now()->subMinute(),
        ]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking).'?comment='.$target->id)
            ->assertOk()
            ->assertSeeHtml('data-mobile-comments open')
            ->assertSeeHtml('data-mobile-comment-highlight')
            ->assertSeeHtml('Linked note')
            ->assertSeeHtml('Newest note')
            ->assertDontSeeHtml('Oldest note')
            ->assertSeeHtml(__('Show older comments'));

        $this->get(route('mobile.booking', $booking).'?comment='.$target->id.'&older=1')
            ->assertOk()
            ->assertSeeHtml('Oldest note')
            ->assertSeeHtml('Linked note');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.comments.items.0.body', 'Oldest note')
            ->assertJsonPath('booking.comments.items.2.body', 'Newest note');
    }

    public function test_opening_a_comment_inbox_notice_lands_on_the_highlighted_row(): void
    {
        [$manager, $member, $booking] = $this->party();
        $comment = Comment::factory()->forBooking($booking)->create([
            'author_id' => $manager->id,
            'body' => 'From the inbox',
        ]);
        $member->notify(new CommentNotification($comment));
        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member);

        $this->get(route('mobile.inbox.show', $row))
            ->assertRedirect(route('mobile.booking', $booking, absolute: false).'?comment='.$comment->id);
    }

    public function test_the_author_can_edit_and_remove_their_comment(): void
    {
        [$manager, $member, $booking] = $this->party();
        $comment = Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Draft',
        ]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-comment-edit')
            ->assertSeeHtml('data-mobile-comment-remove')
            ->assertSeeHtml('data-mobile-sheet="comment-remove"')
            ->assertSeeHtml('data-comment-remove-preview')
            ->assertSeeHtml(__('Remove this comment?'));

        $this->get(route('mobile.booking', $booking).'?edit='.$comment->id)
            ->assertOk()
            ->assertSeeHtml('data-mobile-comments open')
            ->assertSeeHtml('data-mobile-comment-focus')
            ->assertSeeHtml(__('Save'))
            ->assertSeeHtml('data-mobile-comment-cancel');

        $this->post(route('mobile.comments.update', $comment), [
            'body' => 'Final',
        ])
            ->assertRedirect(route('mobile.booking', $booking).'#comment-'.$comment->id)
            ->assertSessionHas('status', __('Comment updated.'));

        $this->assertSame('Final', $comment->fresh()->body);

        $this->post(route('mobile.comments.remove', $comment))
            ->assertRedirect(route('mobile.booking', $booking).'#comment-'.$comment->id);

        $this->assertSoftDeleted($comment);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('Final')
            ->assertSeeHtml(__('Deleted'))
            ->assertDontSeeHtml(__('Restore'));

        $this->post(route('mobile.comments.remove', $comment))
            ->assertRedirect(route('mobile.booking', $booking).'#comment-'.$comment->id);

        $this->assertModelMissing($comment);
    }

    public function test_a_member_cannot_edit_or_remove_someone_elses_comment(): void
    {
        [$manager, $member, $booking, $team] = $this->party();
        $other = User::factory()->create();
        $team->grant($other, MembershipRole::Member);
        $booking->attendees()->attach($other->id, ['status' => BookingAttendeeStatus::Accepted->value]);
        $comment = Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Mine',
        ]);

        $this->actingAs($other);

        $this->post(route('mobile.comments.update', $comment), [
            'body' => 'Hijacked',
        ])->assertForbidden();

        $this->post(route('mobile.comments.remove', $comment))->assertForbidden();

        $this->assertSame('Mine', $comment->fresh()->body);
        $this->assertModelExists($comment);
    }

    public function test_an_outsider_and_a_suspended_member_cannot_read_or_post(): void
    {
        [$manager, $member, $booking, $team] = $this->party();
        $outsider = User::factory()->teamMember(Team::factory()->create())->create();
        $suspended = User::factory()->teamMember($team)->suspended()->create();
        $booking->attendees()->attach($suspended->id, ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($outsider);
        $this->get(route('mobile.booking', $booking))->assertForbidden();
        $this->post(route('mobile.booking.comments.store', $booking), ['body' => 'Nope'])->assertForbidden();

        $this->actingAs($suspended);
        $this->getJson(route('mobile.data.booking', $booking))->assertForbidden();
        $this->post(route('mobile.booking.comments.store', $booking), ['body' => 'Nope'])->assertForbidden();
    }

    public function test_comment_html_is_escaped(): void
    {
        [$manager, $member, $booking] = $this->party();
        Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Hello <script>alert(1)</script> world',
        ]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('Hello')
            ->assertSeeHtml('world')
            ->assertDontSeeHtml('<script>alert(1)</script>');
    }

    public function test_editing_a_task_comment_on_mobile_returns_to_the_full_site(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $assignee = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        resolve(AssignTaskAction::class)($task, $assignee, $manager, invite: false);
        $comment = Comment::factory()->forTask($task->fresh())->create([
            'author_id' => $assignee->id,
            'body' => 'Pads ordered',
        ]);

        $this->actingAs($assignee);

        $this->post(route('mobile.comments.update', $comment), [
            'body' => 'Pads fitted',
        ])->assertRedirect(MobileUrl::fullSite((string) $comment->fresh()->url()));

        $this->assertSame('Pads fitted', $comment->fresh()->body);
    }

    public function test_an_empty_comment_is_rejected(): void
    {
        [, $member, $booking] = $this->party();

        $this->actingAs($member);

        $this->from(route('mobile.booking', $booking))
            ->post(route('mobile.booking.comments.store', $booking), ['body' => ''])
            ->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHasErrors('body');

        $this->assertDatabaseEmpty('comments');
    }

    public function test_an_empty_edit_returns_to_the_open_comment(): void
    {
        [, $member, $booking] = $this->party();
        $comment = Comment::factory()->forBooking($booking)->create([
            'author_id' => $member->id,
            'body' => 'Keep this',
        ]);

        $this->actingAs($member);

        $this->from(route('mobile.booking', $booking))
            ->post(route('mobile.comments.update', $comment), ['body' => ''])
            ->assertRedirect(route('mobile.booking', $booking).'?edit='.$comment->id.'#comment-'.$comment->id)
            ->assertSessionHasErrors('body');

        $this->assertSame('Keep this', $comment->fresh()->body);
    }

    /**
     * @return array{0: User, 1: User, 2: Booking, 3: Team}
     */
    private function party(): array
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $member = User::factory()->create();
        $team->grant($member, MembershipRole::Member);
        $booking = Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
        ]);
        $booking->attendees()->attach($member->id, ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($manager->id, ['status' => BookingAttendeeStatus::Accepted->value]);

        return [$manager, $member, $booking, $team];
    }
}
