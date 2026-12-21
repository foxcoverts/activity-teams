<?php

namespace App\Models;

use App\Enums\InboxAction;
use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Notifications\AttendanceRecordedNotification;
use App\Notifications\BookingDebriefNudgeNotification;
use App\Notifications\BookingHeldNotification;
use App\Notifications\BookingInvitationNotification;
use App\Notifications\BookingLogbookNudgeNotification;
use App\Notifications\BookingSessionReminderNotification;
use App\Notifications\CommentNotification;
use App\Notifications\EmailBouncedNotification;
use App\Notifications\InboundReviewNotification;
use App\Notifications\KeyHolderLeavingNotification;
use App\Notifications\KeyPassedFromNotification;
use App\Notifications\KeyPassedToNotification;
use App\Notifications\KeyReturnedToCupboardNotification;
use App\Notifications\LastManagerLeavingNotification;
use App\Notifications\LeadNeededNotification;
use App\Notifications\ManagerAttentionNudgeNotification;
use App\Notifications\NewsPublishedNotification;
use App\Notifications\TaskHeldNotification;
use App\Notifications\TaskInvitationNotification;
use App\Notifications\TeamInvitationDeclinedNotification;
use App\Support\BookingWhen;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property string $id
 * @property string $type
 * @property string $notifiable_type
 * @property string $notifiable_id
 * @property string|null $team_id
 * @property array<array-key, mixed> $data
 * @property Carbon|null $read_at
 * @property Carbon|null $digest_notified_at
 * @property string|null $outbound_message_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $notifiable
 *
 * @method static \Illuminate\Notifications\DatabaseNotificationCollection<int, static> all($columns = ['*'])
 * @method static \Illuminate\Notifications\DatabaseNotificationCollection<int, static> get($columns = ['*'])
 * @method static Builder<static>|InboxNotification newModelQuery()
 * @method static Builder<static>|InboxNotification newQuery()
 * @method static Builder<static>|InboxNotification outstanding()
 * @method static Builder<static>|InboxNotification query()
 * @method static Builder<static>|InboxNotification read()
 * @method static Builder<static>|InboxNotification unread()
 *
 * @mixin \Eloquent
 */
class InboxNotification extends DatabaseNotification
{
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'digest_notified_at' => 'datetime',
        ];
    }

    /**
     * Mark the row read and digest-notified. Use when the member opens the destination, takes an action, or marks it read. Do not use this after sending the notice's own email — stamp digest only so the unread badge stays.
     */
    public function markReadForDelivery(): void
    {
        $this->forceFill([
            'read_at' => $this->read_at ?? now(),
            'digest_notified_at' => $this->digest_notified_at ?? now(),
        ])->save();
    }

    /**
     * Record that the notice's own email was accepted (queued or sent) without clearing the unread badge.
     */
    public function markDigestNotified(): void
    {
        $this->forceFill([
            'digest_notified_at' => $this->digest_notified_at ?? now(),
        ])->save();
    }

    public function releaseAfterBounce(): void
    {
        $this->forceFill([
            'read_at' => null,
            'digest_notified_at' => null,
        ])->save();
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeOutstanding(Builder $query): void
    {
        $query->whereNull('read_at')->whereNull('digest_notified_at');
    }

    public function isAlwaysEmailable(): bool
    {
        return (bool) ($this->data['always_emailable'] ?? false);
    }

    public function isInAppOnly(): bool
    {
        return (bool) ($this->data['in_app_only'] ?? false);
    }

    public function mailChannel(): ?MailChannel
    {
        $value = $this->data['mail_channel'] ?? null;

        return is_string($value) ? MailChannel::tryFrom($value) : null;
    }

    public function title(): string
    {
        $title = $this->data['title'] ?? null;

        if (filled($title)) {
            return (string) $title;
        }

        return $this->fallbackTitle();
    }

    public function body(): string
    {
        return (string) ($this->data['body'] ?? '');
    }

    /**
     * Line between the title and the body. Coming up uses the live booking so the date follows the reader’s timezone and a later change of time.
     */
    public function context(): string
    {
        if ($this->type === BookingSessionReminderNotification::class) {
            $booking = $this->preferenceSubject();

            if ($booking instanceof Booking && $booking->start_at !== null && $booking->end_at !== null) {
                return BookingWhen::format($booking);
            }
        }

        $stored = $this->data['context'] ?? null;

        return is_string($stored) ? $stored : '';
    }

    public function group(): ?MailGroup
    {
        $value = $this->data['group'] ?? null;

        if (is_string($value)) {
            $group = MailGroup::tryFrom($value);

            if ($group instanceof MailGroup) {
                return $group;
            }
        }

        return $this->mailChannel()?->group()
            ?? ($this->isAlwaysEmailable() ? MailGroup::Manager : null)
            ?? $this->fallbackGroup();
    }

    public function icon(): ?Heroicon
    {
        $value = $this->data['icon'] ?? null;

        if (is_string($value)) {
            foreach (Heroicon::cases() as $icon) {
                if ($icon->value === $value) {
                    return $icon;
                }
            }
        }

        return $this->group()?->getIcon() ?? Heroicon::OutlinedBell;
    }

    private function fallbackTitle(): string
    {
        return match ($this->type) {
            NewsPublishedNotification::class => __('News'),
            CommentNotification::class => __('Comment'),
            BookingInvitationNotification::class,
            BookingHeldNotification::class,
            BookingSessionReminderNotification::class => __('Booking'),
            BookingDebriefNudgeNotification::class => __('Debrief due'),
            BookingLogbookNudgeNotification::class => __('Logbook'),
            ManagerAttentionNudgeNotification::class => __('Needs attention'),
            TaskInvitationNotification::class,
            TaskHeldNotification::class => __('Task'),
            AttendanceRecordedNotification::class => __('Attendance recorded'),
            LeadNeededNotification::class => __('Lead needed'),
            KeyPassedToNotification::class => __('Key passed to you'),
            KeyPassedFromNotification::class => __('Key passed on'),
            KeyReturnedToCupboardNotification::class => __('Key in the cupboard'),
            KeyHolderLeavingNotification::class => __('Keys still assigned'),
            LastManagerLeavingNotification::class => __('Last manager left'),
            TeamInvitationDeclinedNotification::class => __('Invitation declined'),
            EmailBouncedNotification::class => __('Email delivery failed'),
            InboundReviewNotification::class => __('Inbound mail'),
            default => $this->headlineFromType(),
        };
    }

    private function headlineFromType(): string
    {
        $basename = class_basename((string) $this->type);

        if ($basename === '' || $basename === '0') {
            return filled($this->body()) ? $this->body() : __('Notification');
        }

        return (string) str($basename)
            ->before('Notification')
            ->headline();
    }

    private function fallbackGroup(): ?MailGroup
    {
        return match ($this->type) {
            NewsPublishedNotification::class => MailGroup::News,
            CommentNotification::class,
            BookingInvitationNotification::class,
            BookingHeldNotification::class,
            BookingSessionReminderNotification::class,
            BookingDebriefNudgeNotification::class,
            BookingLogbookNudgeNotification::class,
            AttendanceRecordedNotification::class,
            LeadNeededNotification::class => MailGroup::Bookings,
            TaskInvitationNotification::class,
            TaskHeldNotification::class => MailGroup::Tasks,
            KeyPassedToNotification::class,
            KeyPassedFromNotification::class,
            KeyReturnedToCupboardNotification::class,
            KeyHolderLeavingNotification::class => MailGroup::Keys,
            LastManagerLeavingNotification::class,
            TeamInvitationDeclinedNotification::class,
            EmailBouncedNotification::class,
            InboundReviewNotification::class,
            ManagerAttentionNudgeNotification::class => MailGroup::Manager,
            default => null,
        };
    }

    public function actorId(): ?string
    {
        $id = $this->data['actor_id'] ?? null;

        return filled($id) ? (string) $id : null;
    }

    public function resolveActor(): ?User
    {
        $id = $this->actorId();

        if ($id === null) {
            return null;
        }

        return User::query()->whereKey($id)->first();
    }

    /**
     * @return list<InboxAction>
     */
    public function actions(): array
    {
        $raw = $this->data['actions'] ?? [];

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $value): ?InboxAction => is_string($value) ? InboxAction::tryFrom($value) : null,
            $raw,
        )));
    }

    public function hasAction(InboxAction $action): bool
    {
        return in_array($action, $this->actions(), true);
    }

    public function destinationUrl(): ?string
    {
        $url = $this->data['url'] ?? null;

        return filled($url) ? (string) $url : null;
    }

    public function preferenceSubject(): ?Booking
    {
        $type = $this->data['subject_type'] ?? null;
        $id = $this->data['subject_id'] ?? null;

        if ($type !== Booking::class || blank($id)) {
            return null;
        }

        return Booking::query()->whereKey($id)->first();
    }

    public function subjectType(): ?string
    {
        $type = $this->data['subject_type'] ?? null;

        return is_string($type) ? $type : null;
    }

    public function subjectId(): string|int|null
    {
        return $this->data['subject_id'] ?? null;
    }

    public function teamId(): ?string
    {
        if (filled($this->team_id)) {
            return (string) $this->team_id;
        }

        $fromData = $this->data['team_id'] ?? null;

        return filled($fromData) ? (string) $fromData : null;
    }

    /**
     * @param  Collection<int, self>|iterable<int, self>  $notifications
     * @return Collection<string, User>
     */
    public static function actorsFor(iterable $notifications): Collection
    {
        $ids = collect($notifications)
            ->map(fn (self $notification): ?string => $notification->actorId())
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return User::query()->whereKey($ids->all())->get()->keyBy(
            fn (User $user): string => (string) $user->getKey(),
        );
    }
}
