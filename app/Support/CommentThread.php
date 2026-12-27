<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\Commentable;
use App\Enums\MembershipRole;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Shared comment-thread reads for every commentable. Filament and `/m` both
 * use this so visibility, labels and the `?comment=` window stay the same.
 */
final class CommentThread
{
    /**
     * @param  Commentable<*>&Model  $commentable
     */
    public static function shouldShowPanel(Commentable&Model $commentable, User $viewer): bool
    {
        if ($viewer->can('create', [Comment::class, $commentable])) {
            return true;
        }

        return self::visibleFor($commentable, $viewer)->isNotEmpty();
    }

    /**
     * @param  Commentable<*>&Model  $commentable
     * @return Collection<int, Comment>
     */
    public static function visibleFor(Commentable&Model $commentable, User $viewer): Collection
    {
        return $commentable->comments()
            ->withTrashed()
            ->with(['author.teams'])
            ->oldest()
            ->orderBy('id')
            ->get()
            ->each(fn (Comment $comment) => $comment->setRelation('commentable', $commentable))
            ->filter(fn (Comment $comment): bool => $viewer->can('view', $comment))
            ->values();
    }

    /**
     * @param  Commentable<*>&Model  $commentable
     * @return array{
     *     comments: Collection<int, Comment>,
     *     visible: Collection<int, Comment>,
     *     older: Collection<int, Comment>,
     *     target: ?Comment,
     *     can_post: bool,
     *     has_older: bool,
     *     show_older: bool,
     *     show_panel: bool
     * }
     */
    public static function thread(
        Commentable&Model $commentable,
        User $viewer,
        ?string $highlightId = null,
        bool $showOlder = false,
    ): array {
        $comments = self::visibleFor($commentable, $viewer);
        $target = self::target($comments, $highlightId);
        $window = self::window($comments, $target, $showOlder);
        $canPost = $viewer->can('create', [Comment::class, $commentable]);
        $hasOlder = $window['older']->isNotEmpty();

        return [
            'comments' => $comments,
            'visible' => $window['visible'],
            'older' => $window['older'],
            'target' => $target,
            'can_post' => $canPost,
            'has_older' => $hasOlder,
            'show_older' => $showOlder && $hasOlder,
            'show_panel' => $canPost || $window['visible']->isNotEmpty() || ($hasOlder && ! $showOlder),
        ];
    }

    /**
     * @param  Commentable<*>&Model  $commentable
     */
    public static function find(Commentable&Model $commentable, string $id): ?Comment
    {
        $comment = $commentable->comments()->withTrashed()->whereKey($id)->first();

        if (! $comment instanceof Comment) {
            return null;
        }

        return $comment->setRelation('commentable', $commentable);
    }

    /**
     * @param  Commentable<*>&Model  $commentable
     * @return array{
     *     id: string,
     *     body: string,
     *     author: string,
     *     author_id: ?string,
     *     when: string,
     *     when_full: string,
     *     when_iso: string,
     *     state: string,
     *     trashed: bool,
     *     highlight: bool,
     *     is_manager: bool,
     *     is_lead: bool,
     *     is_assignee: bool,
     *     can_edit: bool,
     *     can_remove: bool,
     *     can_restore: bool
     * }
     */
    public static function row(
        Comment $comment,
        Commentable&Model $commentable,
        User $viewer,
        ?Comment $target,
    ): array {
        $author = $comment->author;
        $team = $commentable->commentTeam();

        return [
            'id' => (string) $comment->getKey(),
            'body' => $comment->body,
            'author' => $author->name ?? __('someone'),
            'author_id' => $author instanceof User ? (string) $author->getKey() : null,
            'when' => self::when($comment, $viewer),
            'when_full' => self::whenFull($comment, $viewer),
            'when_iso' => self::whenIso($comment, $viewer),
            'state' => self::state($comment),
            'trashed' => $comment->trashed(),
            'highlight' => $target instanceof Comment && $comment->is($target),
            'is_manager' => $author instanceof User && $team instanceof Team && $author->roleOn($team) === MembershipRole::Manager,
            'is_lead' => $author instanceof User && $commentable instanceof Booking && $commentable->isLead($author),
            'is_assignee' => $author instanceof User && $commentable instanceof Task && $commentable->isAssignedTo($author),
            'can_edit' => $viewer->can('update', $comment),
            'can_remove' => $comment->trashed()
                ? $viewer->can('forceDelete', $comment)
                : $viewer->can('delete', $comment),
            'can_restore' => $viewer->can('restore', $comment),
        ];
    }

    /**
     * Closed-section summary: "Comments (5), latest from Ada".
     *
     * @param  Collection<int, Comment>  $comments
     */
    public static function summary(Collection $comments): string
    {
        $count = $comments->count();

        if ($count === 0) {
            return __('Comments');
        }

        $name = $comments->last()?->author?->name;

        if (! is_string($name) || $name === '') {
            return self::summaryShort($comments);
        }

        return __('Comments (:count), latest from :name', [
            'count' => $count,
            'name' => $name,
        ]);
    }

    /**
     * Open-section summary: "Comments (5)".
     *
     * @param  Collection<int, Comment>  $comments
     */
    public static function summaryShort(Collection $comments): string
    {
        $count = $comments->count();

        return $count === 0
            ? __('Comments')
            : __('Comments (:count)', ['count' => $count]);
    }

    /**
     * @param  Collection<int, Comment>  $comments
     */
    public static function target(Collection $comments, ?string $highlightId): ?Comment
    {
        if ($highlightId === null || $highlightId === '') {
            return null;
        }

        $match = $comments->first(
            fn (Comment $comment): bool => (string) $comment->getKey() === $highlightId,
        );

        return $match instanceof Comment ? $match : null;
    }

    /**
     * When a `?comment=` target is in the feed, older rows stay hidden until asked for.
     *
     * @param  Collection<int, Comment>  $comments
     * @return array{visible: Collection<int, Comment>, older: Collection<int, Comment>}
     */
    public static function window(Collection $comments, ?Comment $target, bool $showOlder): array
    {
        if (! $target instanceof Comment) {
            return [
                'visible' => $comments,
                'older' => collect(),
            ];
        }

        $older = $comments
            ->filter(fn (Comment $comment): bool => self::isOlderThan($comment, $target))
            ->values();
        $rest = $comments
            ->reject(fn (Comment $comment): bool => self::isOlderThan($comment, $target))
            ->values();

        return [
            'visible' => $showOlder ? $comments : $rest,
            'older' => $older,
        ];
    }

    /**
     * Same window as {@see window()}, for payload rows that are already oldest-first.
     *
     * @param  list<array{id: string}>  $items
     * @return array{visible: list<array{id: string}>, older: list<array{id: string}>, has_older: bool, highlight_id: ?string}
     */
    public static function windowRows(array $items, ?string $highlightId, bool $showOlder): array
    {
        $index = null;

        if (is_string($highlightId) && $highlightId !== '') {
            foreach ($items as $position => $item) {
                if ($item['id'] === $highlightId) {
                    $index = $position;
                    break;
                }
            }
        }

        if ($index === null) {
            return [
                'visible' => $items,
                'older' => [],
                'has_older' => false,
                'highlight_id' => null,
            ];
        }

        $older = array_slice($items, 0, $index);
        $rest = array_slice($items, $index);

        return [
            'visible' => $showOlder ? $items : $rest,
            'older' => $older,
            'has_older' => $older !== [],
            'highlight_id' => $highlightId,
        ];
    }

    public static function isOlderThan(Comment $comment, Comment $target): bool
    {
        if ($comment->created_at?->lt($target->created_at)) {
            return true;
        }

        return $comment->created_at?->equalTo($target->created_at)
            && strcmp((string) $comment->getKey(), (string) $target->getKey()) < 0;
    }

    private static function when(Comment $comment, User $viewer): string
    {
        $at = self::postedAt($comment, $viewer);

        if (! $at instanceof Carbon) {
            return '';
        }

        if ($at->greaterThan(now()->subMinute())) {
            return __('just now');
        }

        return $at->diffForHumans();
    }

    private static function whenFull(Comment $comment, User $viewer): string
    {
        return self::postedAt($comment, $viewer)?->format('j M Y, H:i') ?? '';
    }

    private static function whenIso(Comment $comment, User $viewer): string
    {
        return self::postedAt($comment, $viewer)?->toIso8601String() ?? '';
    }

    private static function postedAt(Comment $comment, User $viewer): ?Carbon
    {
        return $comment->created_at?->timezone($viewer->timezoneName());
    }

    private static function state(Comment $comment): string
    {
        if ($comment->trashed()) {
            return __('Deleted');
        }

        if ($comment->wasManuallyEdited()) {
            return __('Edited');
        }

        if ($comment->via->showsInThreadMeta()) {
            return $comment->via->getLabel();
        }

        return '';
    }
}
