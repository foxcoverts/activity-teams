<?php

namespace App\Notifications\Channels;

use App\Models\InboxNotification;
use App\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;
use RuntimeException;

class InboxDatabaseChannel extends DatabaseChannel
{
    /**
     * @param  mixed  $notifiable
     */
    public function send($notifiable, Notification $notification): mixed
    {
        if ($this->shouldCollapse($notification)) {
            $existing = $this->findCollapsible($notifiable, $notification);

            if ($existing instanceof InboxNotification) {
                return $this->updateCollapsed($existing, $notifiable, $notification);
            }
        }

        return parent::send($notifiable, $notification);
    }

    /**
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);

        if (! method_exists($notification, 'inboxTeam')) {
            return $payload;
        }

        $team = $notification->inboxTeam($notifiable);

        if (! $team instanceof Team) {
            return $payload;
        }

        $payload['team_id'] = $team->getKey();

        return $payload;
    }

    private function shouldCollapse(Notification $notification): bool
    {
        return method_exists($notification, 'inboxCollapses')
            && $notification->inboxCollapses();
    }

    /**
     * @param  mixed  $notifiable
     */
    private function findCollapsible($notifiable, Notification $notification): ?InboxNotification
    {
        if (! is_object($notifiable) || ! method_exists($notifiable, 'notifications')) {
            return null;
        }

        $query = $notifiable->notifications()
            ->where('type', $notification::class);

        $subject = method_exists($notification, 'inboxSubject')
            ? $notification->inboxSubject()
            : null;

        if ($subject instanceof Model) {
            $query
                ->where('data->subject_type', $subject::class)
                ->where('data->subject_id', $subject->getKey());
        }

        /** @var InboxNotification|null $existing */
        $existing = $query->latest()->first();

        return $existing;
    }

    /**
     * @param  mixed  $notifiable
     */
    private function updateCollapsed(InboxNotification $existing, $notifiable, Notification $notification): InboxNotification
    {
        if (! method_exists($notification, 'toDatabase')) {
            throw new RuntimeException('Notification is missing toDatabase.');
        }

        $data = $this->getData($notifiable, $notification);
        $teamId = null;

        if (method_exists($notification, 'inboxTeam')) {
            $team = $notification->inboxTeam($notifiable);
            $teamId = $team instanceof Team ? $team->getKey() : null;
        }

        $existing->forceFill([
            'data' => $data,
            'team_id' => $teamId ?? $existing->team_id,
            'read_at' => null,
            'digest_notified_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ])->save();

        $this->pruneSiblings($notifiable, $notification, $existing);

        return $existing->refresh();
    }

    /**
     * @param  mixed  $notifiable
     */
    private function pruneSiblings($notifiable, Notification $notification, InboxNotification $keep): void
    {
        if (! is_object($notifiable) || ! method_exists($notifiable, 'notifications')) {
            return;
        }

        $query = $notifiable->notifications()
            ->where('type', $notification::class)
            ->whereKeyNot($keep->getKey());

        $subject = method_exists($notification, 'inboxSubject')
            ? $notification->inboxSubject()
            : null;

        if ($subject instanceof Model) {
            $query
                ->where('data->subject_type', $subject::class)
                ->where('data->subject_id', $subject->getKey());
        }

        $query->each(fn (InboxNotification $row) => $row->delete());
    }
}
