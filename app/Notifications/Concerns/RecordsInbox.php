<?php

namespace App\Notifications\Concerns;

use App\Enums\InboxAction;
use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Models\Team;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

trait RecordsInbox
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['inbox-database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $subject = $this->inboxSubject();
        $team = $this->inboxTeam($notifiable);
        $group = $this->inboxGroup();
        $icon = $this->inboxIcon();
        $actorId = $this->inboxActorId();
        $actions = array_map(
            static fn (InboxAction $action): string => $action->value,
            $this->inboxActions(),
        );

        $context = $this->inboxContext($notifiable);

        $payload = [
            'title' => $this->inboxTitle($notifiable),
            'body' => $this->inboxBody($notifiable),
            'context' => filled($context) ? $context : null,
            'url' => $this->inboxUrl($notifiable),
            'mail_channel' => $this->inboxChannel()?->value,
            'group' => $group?->value,
            'icon' => $icon?->value,
            'actor_id' => $actorId,
            'actions' => $actions,
            'always_emailable' => $this->inboxAlwaysEmailable(),
            'in_app_only' => $this->inboxInAppOnly(),
            'subject_type' => $subject instanceof Model ? $subject::class : null,
            'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
            'rebuild' => $this->inboxRebuild(),
        ];

        if ($team instanceof Team) {
            $payload['team_id'] = $team->getKey();
        }

        return $payload;
    }

    public function inboxTeam(?object $notifiable = null): ?Team
    {
        return null;
    }

    abstract public function inboxTitle(object $notifiable): string;

    abstract public function inboxBody(object $notifiable): string;

    /**
     * Short line shown between the title and the body. Empty when the notice has no extra context.
     */
    public function inboxContext(object $notifiable): ?string
    {
        return null;
    }

    /**
     * Destination for this notice. Every sent notice returns a URL. Do not send from a branch that would return null. `ViewNotification` marks the row read and redirects here. The notification centre may also show the row without redirecting.
     */
    abstract public function inboxUrl(object $notifiable): ?string;

    /**
     * @return array<string, mixed>
     */
    abstract public function inboxRebuild(): array;

    public function inboxChannel(): ?MailChannel
    {
        return null;
    }

    public function inboxGroup(): ?MailGroup
    {
        $channel = $this->inboxChannel();

        if ($channel instanceof MailChannel) {
            return $channel->group();
        }

        if ($this->inboxAlwaysEmailable()) {
            return MailGroup::Manager;
        }

        return null;
    }

    public function inboxIcon(): ?Heroicon
    {
        return $this->inboxGroup()?->getIcon();
    }

    public function inboxActorId(): ?string
    {
        return null;
    }

    /**
     * @return list<InboxAction>
     */
    public function inboxActions(): array
    {
        return [];
    }

    public function inboxAlwaysEmailable(): bool
    {
        return false;
    }

    public function inboxInAppOnly(): bool
    {
        return false;
    }

    public function inboxSubject(): ?Model
    {
        return null;
    }

    /**
     * When true, an existing row of the same type and subject for this notifiable (read or unread) is updated in place, resurfaced as unread, and older siblings are removed.
     */
    public function inboxCollapses(): bool
    {
        return false;
    }
}
