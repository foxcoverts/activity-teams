<?php

namespace App\Notifications;

use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use App\Notifications\Messages\MailMessage;
use App\Support\InboundMailAddress;
use App\Support\MailPreference;
use App\Support\TeamMailIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TaskOverdueNotification extends Notification implements ClearsWhenSubjectViewed
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Task $task)
    {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        return __('Task overdue');
    }

    public function inboxBody(object $notifiable): string
    {
        return $this->task->summary;
    }

    public function inboxCollapses(): bool
    {
        return true;
    }

    public function inboxUrl(object $notifiable): ?string
    {
        return TaskResource::getUrl('view', ['record' => $this->task], panel: 'teams', tenant: $this->task->team);
    }

    public function inboxChannel(): ?MailChannel
    {
        return MailChannel::TasksUpdates;
    }

    public function inboxSubject(): ?Task
    {
        return $this->task;
    }

    public function inboxTeam(?object $notifiable = null): ?Team
    {
        return $this->task->team;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxRebuild(): array
    {
        return [
            'task_id' => $this->task->getKey(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        return new self(Task::query()->whereKey($data['rebuild']['task_id'])->firstOrFail());
    }

    public function toMail(User $notifiable): MailMessage
    {
        $task = $this->task;
        $team = $task->team;
        $assignee = $task->assignee();
        $due = $task->due_at === null
            ? null
            : localDate($task->due_at, config('app.timezone'))->isoFormat('ddd D MMM YYYY HH:mm');

        $mail = (new MailMessage)
            ->replyTo(InboundMailAddress::forTask($task))
            ->subject(__('Task overdue: :summary', ['summary' => $task->summary]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        if ($assignee instanceof User && $assignee->is($notifiable)) {
            $mail
                ->line(__('**:summary** is assigned to you and was due :due.', ['summary' => $task->summary, 'due' => $due]))
                ->line(__('Please finish the task and mark it complete, or let a team manager know if it needs a new due date.'));
        } else {
            $mail
                ->line(__('**:summary** on :team was due :due.', [
                    'summary' => $task->summary,
                    'team' => $team?->name,
                    'due' => $due,
                ]))
                ->line($assignee instanceof User
                    ? __('It is assigned to **:assignee** and is not complete yet. Check in with them, or change the due date or assignee.', ['assignee' => $assignee->name])
                    : __('Nobody is assigned to it yet. Assign someone, or change the due date.'));
        }

        $mail->action(__('View task'), (string) $this->inboxUrl($notifiable));

        if ($team instanceof Team) {
            TeamMailIdentity::applyToMailMessage($mail, $team);
        }

        return MailPreference::withFooter($mail, $notifiable, MailGroup::Tasks);
    }
}
