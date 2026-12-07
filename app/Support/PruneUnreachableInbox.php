<?php

namespace App\Support;

use App\Models\Comment;
use App\Models\InboxNotification;
use App\Models\Key;
use App\Models\User;
use App\Notifications\CommentNotification;
use App\Notifications\KeyPassedFromNotification;
use App\Notifications\KeyPassedToNotification;
use App\Notifications\KeyReturnedToCupboardNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

final class PruneUnreachableInbox
{
    /**
     * Key notices written before the key was stored as the subject.
     *
     * @var list<class-string>
     */
    private const LEGACY_KEY_TYPES = [
        KeyPassedFromNotification::class,
        KeyPassedToNotification::class,
        KeyReturnedToCupboardNotification::class,
    ];

    public static function forModel(Model $model): void
    {
        InboxNotification::query()
            ->where('data->subject_type', $model::class)
            ->where('data->subject_id', $model->getKey())
            ->delete();

        if ($model instanceof Key) {
            InboxNotification::query()
                ->whereIn('type', self::LEGACY_KEY_TYPES)
                ->where('data->rebuild->key_id', $model->getKey())
                ->delete();
        }
    }

    public static function forComment(Comment $comment): void
    {
        InboxNotification::query()
            ->where('type', CommentNotification::class)
            ->where('data->rebuild->comment_id', $comment->getKey())
            ->delete();
    }

    public static function forUser(User $user): void
    {
        self::prune($user->notifications()->get());
    }

    /**
     * Drop notices whose subject, comment, or key is gone, and return the rest.
     *
     * A soft-deleted comment still has its booking or task page, so that notice stays.
     * A soft-deleted news post does not: the member page no longer opens it.
     *
     * @param  Collection<int, InboxNotification>  $notifications
     * @return Collection<int, InboxNotification>
     */
    public static function prune(Collection $notifications): Collection
    {
        if ($notifications->isEmpty()) {
            return $notifications;
        }

        $drop = self::unreachableKeys($notifications);

        if ($drop === []) {
            return $notifications;
        }

        InboxNotification::query()->whereKey($drop)->delete();

        return $notifications
            ->reject(fn (InboxNotification $notification): bool => in_array((string) $notification->getKey(), $drop, true))
            ->values();
    }

    /**
     * @param  Collection<int, InboxNotification>  $notifications
     * @return list<string>
     */
    private static function unreachableKeys(Collection $notifications): array
    {
        $drop = self::missingSubjects($notifications);
        $dropped = array_fill_keys($drop, true);

        array_push($drop, ...self::missingComments($notifications, $dropped));
        $dropped = array_fill_keys($drop, true);
        array_push($drop, ...self::missingLegacyKeys($notifications, $dropped));

        return array_values(array_unique($drop));
    }

    /**
     * @param  Collection<int, InboxNotification>  $notifications
     * @return list<string>
     */
    private static function missingSubjects(Collection $notifications): array
    {
        /** @var array<class-string<Model>, array<string, list<string>>> $grouped */
        $grouped = [];

        foreach ($notifications as $notification) {
            $type = $notification->subjectType();
            $id = $notification->subjectId();

            if (! is_string($type) || ! filled($id) || ! class_exists($type) || ! is_subclass_of($type, Model::class)) {
                continue;
            }

            $grouped[$type][(string) $id][] = (string) $notification->getKey();
        }

        $missing = [];

        foreach ($grouped as $class => $ids) {
            $keyName = (new $class)->getKeyName();
            $query = $class::query();

            if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                $query->withoutTrashed();
            }

            $existing = array_fill_keys(
                $query->whereKey(array_keys($ids))->pluck($keyName)->map(fn (mixed $id): string => (string) $id)->all(),
                true,
            );

            foreach ($ids as $subjectId => $notificationIds) {
                if (! isset($existing[$subjectId])) {
                    array_push($missing, ...$notificationIds);
                }
            }
        }

        return $missing;
    }

    /**
     * @param  Collection<int, InboxNotification>  $notifications
     * @param  array<string, true>  $already
     * @return list<string>
     */
    private static function missingComments(Collection $notifications, array $already): array
    {
        /** @var array<string, list<string>> $byComment */
        $byComment = [];

        foreach ($notifications as $notification) {
            $key = (string) $notification->getKey();

            if ($notification->type !== CommentNotification::class || isset($already[$key])) {
                continue;
            }

            $commentId = $notification->data['rebuild']['comment_id'] ?? null;

            if (! filled($commentId)) {
                continue;
            }

            $byComment[(string) $commentId][] = $key;
        }

        if ($byComment === []) {
            return [];
        }

        $existing = array_fill_keys(
            Comment::withTrashed()->whereKey(array_keys($byComment))->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(),
            true,
        );

        $missing = [];

        foreach ($byComment as $commentId => $notificationIds) {
            if (! isset($existing[$commentId])) {
                array_push($missing, ...$notificationIds);
            }
        }

        return $missing;
    }

    /**
     * @param  Collection<int, InboxNotification>  $notifications
     * @param  array<string, true>  $already
     * @return list<string>
     */
    private static function missingLegacyKeys(Collection $notifications, array $already): array
    {
        /** @var array<string, list<string>> $byKey */
        $byKey = [];

        foreach ($notifications as $notification) {
            $notificationKey = (string) $notification->getKey();

            if (! in_array($notification->type, self::LEGACY_KEY_TYPES, true) || isset($already[$notificationKey])) {
                continue;
            }

            $keyId = $notification->data['rebuild']['key_id'] ?? null;

            if (! filled($keyId)) {
                continue;
            }

            $byKey[(string) $keyId][] = $notificationKey;
        }

        if ($byKey === []) {
            return [];
        }

        $existing = array_fill_keys(
            Key::query()->whereKey(array_keys($byKey))->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(),
            true,
        );

        $missing = [];

        foreach ($byKey as $keyId => $notificationIds) {
            if (! isset($existing[$keyId])) {
                array_push($missing, ...$notificationIds);
            }
        }

        return $missing;
    }
}
