<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\InboxNotification;
use App\Models\User;
use App\Notifications\AttendanceRecordedNotification;
use App\Notifications\BookingDebriefNudgeNotification;
use App\Notifications\BookingHeldNotification;
use App\Notifications\BookingInvitationNotification;
use App\Notifications\BookingLogbookNudgeNotification;
use App\Notifications\BookingSessionReminderNotification;
use App\Notifications\CommentNotification;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use App\Notifications\ManagerAttentionNudgeNotification;
use App\Notifications\MerchandiseBasketStaleNotification;
use App\Notifications\MerchandiseOrderApprovedNotification;
use App\Notifications\MerchandiseOrderRejectedNotification;
use App\Notifications\NewsPublishedNotification;
use App\Notifications\TaskHeldNotification;
use App\Notifications\TaskInvitationNotification;
use App\Notifications\TaskOverdueNotification;
use Illuminate\Database\Eloquent\Model;

final class MarkSubjectInboxRead
{
    /**
     * Opt-in attention notices cleared when their subject is viewed.
     * Keep in sync with classes that implement ClearsWhenSubjectViewed.
     *
     * @var list<class-string<ClearsWhenSubjectViewed>>
     */
    private const array TYPES = [
        AttendanceRecordedNotification::class,
        BookingDebriefNudgeNotification::class,
        BookingHeldNotification::class,
        BookingInvitationNotification::class,
        BookingLogbookNudgeNotification::class,
        BookingSessionReminderNotification::class,
        CommentNotification::class,
        ManagerAttentionNudgeNotification::class,
        MerchandiseBasketStaleNotification::class,
        MerchandiseOrderApprovedNotification::class,
        MerchandiseOrderRejectedNotification::class,
        NewsPublishedNotification::class,
        TaskHeldNotification::class,
        TaskInvitationNotification::class,
        TaskOverdueNotification::class,
    ];

    public function __invoke(?User $user, Model $subject): void
    {
        if (! $user instanceof User) {
            return;
        }

        $user->unreadNotifications()
            ->whereIn('type', self::TYPES)
            ->where('data->subject_type', $subject::class)
            ->where('data->subject_id', $subject->getKey())
            ->orderBy('id')
            ->get()
            ->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }
}
