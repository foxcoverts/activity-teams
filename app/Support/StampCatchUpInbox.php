<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\InboxNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class StampCatchUpInbox
{
    /**
     * @param  class-string  $type
     */
    public static function markDigestNotified(User $user, string $type, Model $subject): void
    {
        $user->notifications()
            ->whereNull('read_at')
            ->where('type', $type)
            ->where('data->subject_type', $subject::class)
            ->where('data->subject_id', $subject->getKey())
            ->latest()
            ->get()
            ->each(fn (InboxNotification $row) => $row->markDigestNotified());
    }
}
