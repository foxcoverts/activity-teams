<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\RespondToTaskAssigneeAction;
use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Enums\TaskAttendeeStatus;
use App\Mail\CombinedDigestMail;
use App\Models\InboxNotification;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TaskOverdueNotification;
use App\Support\CombinedDigest;
use App\Support\MailPreference;
use App\Support\OverdueTaskNudge;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class OverdueTaskNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->withTasks()->create();
        $this->manager = User::factory()->teamManager($this->team)->create();
    }

    public function test_the_assignee_and_each_manager_get_one_notice_and_the_task_is_stamped(): void
    {
        $otherManager = User::factory()->teamManager($this->team)->create();
        $assignee = User::factory()->teamMember($this->team)->create();
        $task = $this->overdueTask(assignee: $assignee);

        resolve(OverdueTaskNudge::class)->record();
        resolve(OverdueTaskNudge::class)->record();

        foreach ([$assignee, $this->manager, $otherManager] as $user) {
            $this->assertSame(1, $this->overdueRows($user)->count());
        }

        $this->assertInstanceOf(Carbon::class, $task->fresh()->overdue_notified_at);
    }

    public function test_an_assignee_who_manages_the_team_gets_a_single_notice(): void
    {
        $this->overdueTask(assignee: $this->manager);

        resolve(OverdueTaskNudge::class)->record();

        $this->assertSame(1, $this->overdueRows($this->manager)->count());
    }

    public function test_unassigned_and_declined_tasks_go_to_managers_only(): void
    {
        $decliner = User::factory()->teamMember($this->team)->create();
        $this->overdueTask();
        $this->overdueTask(assignee: $decliner, status: TaskAttendeeStatus::Declined);

        resolve(OverdueTaskNudge::class)->record();

        $this->assertSame(2, $this->overdueRows($this->manager)->count());
        $this->assertSame(0, $this->overdueRows($decliner)->count());
    }

    public function test_tasks_on_a_team_without_the_tasks_feature_are_skipped(): void
    {
        $this->team->forceFill(['features' => []])->save();
        $task = $this->overdueTask();

        resolve(OverdueTaskNudge::class)->record();

        $this->assertSame(0, $this->overdueRows($this->manager)->count());
        $this->assertNull($task->fresh()->overdue_notified_at);
    }

    public function test_the_assignee_completing_the_task_clears_every_notice_before_the_digest(): void
    {
        $assignee = User::factory()->teamMember($this->team)->create();
        $task = $this->overdueTask(assignee: $assignee);
        resolve(OverdueTaskNudge::class)->record();

        resolve(RespondToTaskAssigneeAction::class)($task->fresh(), $assignee, TaskAttendeeStatus::Completed);

        $this->assertAllNoticesRead([$assignee, $this->manager]);

        Mail::fake();
        resolve(CombinedDigest::class)->sendAll();
        Mail::assertNothingOutgoing();
    }

    public function test_a_manager_cancelling_the_task_clears_every_notice(): void
    {
        $assignee = User::factory()->teamMember($this->team)->create();
        $task = $this->overdueTask(assignee: $assignee);
        resolve(OverdueTaskNudge::class)->record();

        $task->fresh()->markCancelled();

        $this->assertAllNoticesRead([$assignee, $this->manager]);
    }

    public function test_only_moving_the_due_date_into_the_future_rearms_the_notice(): void
    {
        $task = $this->overdueTask();
        resolve(OverdueTaskNudge::class)->record();

        $task->update(['due_at' => now()->subDays(3)]);
        $this->assertInstanceOf(Carbon::class, $task->fresh()->overdue_notified_at);

        $task->update(['due_at' => now()->addDay()]);
        $this->assertNull($task->fresh()->overdue_notified_at);
    }

    public function test_a_single_overdue_notice_is_emailed_on_its_own_from_the_team(): void
    {
        $task = $this->overdueTask();

        resolve(CombinedDigest::class)->sendAll();

        $sent = $this->sentMessages();
        $this->assertCount(1, $sent);
        $message = $sent->first()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);
        $this->assertSame('Task overdue: '.$task->summary, $message->getSubject());
        $this->assertSame($this->team->mailFromAddress(), $message->getFrom()[0]->getAddress());
        $html = $message->getHtmlBody();
        $this->assertIsString($html);
        $this->assertStringContainsString('Nobody is assigned to it yet.', $html);

        $row = $this->overdueRows($this->manager)->sole();
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
    }

    public function test_several_overdue_notices_are_counted_in_the_team_digest(): void
    {
        Mail::fake();
        $this->overdueTask();
        $this->overdueTask();

        resolve(CombinedDigest::class)->sendAll();

        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => $mail->hasTo($this->manager->email)
            && $mail->outstanding === 2
            && $mail->team?->is($this->team));
    }

    public function test_turning_off_task_updates_keeps_the_notice_but_sends_no_email(): void
    {
        $assignee = User::factory()->teamMember($this->team)->create();
        MailPreference::save($assignee, MailGroup::Tasks, [MailChannel::TasksUpdates->value => '0']);
        MailPreference::save($this->manager, MailGroup::Tasks, [MailChannel::TasksUpdates->value => '0']);
        $this->overdueTask(assignee: $assignee);

        resolve(CombinedDigest::class)->sendAll();

        $this->assertCount(0, $this->sentMessages());
        $this->assertSame(1, $this->overdueRows($assignee)->whereNull('read_at')->count());
    }

    /**
     * @return Collection<int, SentMessage>
     */
    private function sentMessages(): Collection
    {
        $mailer = resolve(Factory::class)->mailer();
        $this->assertInstanceOf(Mailer::class, $mailer);

        $transport = $mailer->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return $transport->messages();
    }

    private function overdueTask(?User $assignee = null, TaskAttendeeStatus $status = TaskAttendeeStatus::Accepted): Task
    {
        $task = Task::factory()->forTeam($this->team)->create(['due_at' => now()->subHour()]);

        if ($assignee instanceof User) {
            TaskAttendance::query()->create([
                'task_id' => $task->id,
                'user_id' => $assignee->id,
                'status' => $status,
            ]);
        }

        return $task;
    }

    /**
     * @return Builder<InboxNotification>
     */
    private function overdueRows(User $user): Builder
    {
        return InboxNotification::query()
            ->where('notifiable_id', $user->getKey())
            ->where('type', TaskOverdueNotification::class);
    }

    /**
     * @param  list<User>  $users
     */
    private function assertAllNoticesRead(array $users): void
    {
        foreach ($users as $user) {
            $this->assertSame(1, $this->overdueRows($user)->count());
            $this->assertSame(0, $this->overdueRows($user)->whereNull('read_at')->count());
        }
    }
}
