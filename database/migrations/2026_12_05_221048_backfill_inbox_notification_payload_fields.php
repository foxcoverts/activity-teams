<?php

use App\Enums\MailGroup;
use App\Models\InboxNotification;
use App\Models\Team;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;

return new class extends Migration
{
    /**
     * Persist group/icon (and related centre payload keys) onto rows written before
     * those fields were stored, so filters can use data->group alone.
     */
    public function up(): void
    {
        InboxNotification::query()
            ->orderBy('id')
            ->chunkById(100, function (Collection $notifications): void {
                foreach ($notifications as $notification) {
                    $this->backfill($notification);
                }
            });
    }

    public function down(): void
    {
        // Backfilled JSON keys are indistinguishable from values written by new notices.
    }

    private function backfill(InboxNotification $notification): void
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;
        $changed = false;

        $group = $notification->group();

        if ($group instanceof MailGroup && blank($data['group'] ?? null)) {
            $data['group'] = $group->value;
            $changed = true;
        }

        if (blank($data['icon'] ?? null) && $group instanceof MailGroup) {
            $data['icon'] = $group->getIcon()->value;
            $changed = true;
        }

        if (! array_key_exists('actions', $data)) {
            $data['actions'] = [];
            $changed = true;
        }

        if (! array_key_exists('actor_id', $data)) {
            $data['actor_id'] = $this->resolveActorId($notification);
            $changed = true;
        }

        $teamId = filled($notification->team_id)
            ? (string) $notification->team_id
            : $this->resolveTeamId($notification);

        if (filled($teamId) && blank($data['team_id'] ?? null)) {
            $data['team_id'] = $teamId;
            $changed = true;
        }

        if (! $changed && (string) $notification->team_id === (string) $teamId) {
            return;
        }

        $notification->forceFill([
            'data' => $data,
            'team_id' => $teamId ?: $notification->team_id,
        ])->save();
    }

    private function resolveActorId(InboxNotification $notification): ?string
    {
        $instance = $this->rebuildNotification($notification);

        if ($instance === null || ! method_exists($instance, 'inboxActorId')) {
            return null;
        }

        $actorId = $instance->inboxActorId();

        return filled($actorId) ? (string) $actorId : null;
    }

    private function resolveTeamId(InboxNotification $notification): ?string
    {
        $fromData = $notification->data['team_id'] ?? null;

        if (filled($fromData)) {
            return (string) $fromData;
        }

        $instance = $this->rebuildNotification($notification);

        if ($instance !== null && method_exists($instance, 'inboxTeam')) {
            $team = $instance->inboxTeam();

            if ($team instanceof Team) {
                return (string) $team->getKey();
            }
        }

        $subjectType = $notification->subjectType();
        $subjectId = $notification->subjectId();

        if (! is_string($subjectType) || blank($subjectId) || ! class_exists($subjectType)) {
            return null;
        }

        $subject = $subjectType::query()->find($subjectId);

        if ($subject === null || ! isset($subject->team_id) || blank($subject->team_id)) {
            return null;
        }

        return (string) $subject->team_id;
    }

    private function rebuildNotification(InboxNotification $notification): ?object
    {
        $type = $notification->type;

        if (! is_string($type) || ! class_exists($type) || ! method_exists($type, 'fromInbox')) {
            return null;
        }

        try {
            return $type::fromInbox($notification->data);
        } catch (Throwable) {
            return null;
        }
    }
};
