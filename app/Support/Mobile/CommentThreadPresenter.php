<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Contracts\Commentable;
use App\Models\Comment;
use App\Models\User;
use App\Support\Avatars;
use App\Support\CommentThread;
use App\Support\Palette;
use Illuminate\Database\Eloquent\Model;

/**
 * `/m` payload for a comment thread. Works for any commentable; the caller
 * supplies the screen URL and the post URL for that commentable.
 */
final class CommentThreadPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * Full thread for the snapshot. Highlighting a `?comment=` row is a view concern
     * so the offline copy still has every comment this viewer may read.
     *
     * @param  Commentable<*>&Model  $commentable
     * @return ?array{
     *     summary: string,
     *     summary_short: string,
     *     can_post: bool,
     *     page_url: string,
     *     post_url: string,
     *     items: list<array<string, mixed>>
     * }
     */
    public function for(Commentable&Model $commentable, string $pageUrl, string $postUrl): ?array
    {
        if (! CommentThread::shouldShowPanel($commentable, $this->viewer)) {
            return null;
        }

        $thread = CommentThread::thread($commentable, $this->viewer);

        return [
            'summary' => CommentThread::summary($thread['comments']),
            'summary_short' => CommentThread::summaryShort($thread['comments']),
            'can_post' => $thread['can_post'],
            'page_url' => $pageUrl,
            'post_url' => $postUrl,
            'items' => $thread['comments']
                ->map(fn (Comment $comment): array => $this->item($comment, $commentable))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  Commentable<*>&Model  $commentable
     * @return array<string, mixed>
     */
    private function item(Comment $comment, Commentable&Model $commentable): array
    {
        $row = CommentThread::row($comment, $commentable, $this->viewer, null);
        $author = $comment->author;

        return [
            ...$row,
            'avatar_url' => $author instanceof User ? Avatars::userUrl($author, 64) : '',
            'body_html' => MobileUrl::rewriteHtml((string) str($row['body'])->inlineMarkdown([
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
                'renderer' => ['soft_break' => "<br />\n"],
            ])),
            'edit_url' => route('mobile.comments.update', $comment),
            'remove_url' => route('mobile.comments.remove', $comment),
            'manager_tone' => ChipTone::vars(Palette::manager()),
            'lead_tone' => ChipTone::vars(Palette::informative()),
            'assignee_tone' => ChipTone::vars(Palette::informative()),
        ];
    }
}
