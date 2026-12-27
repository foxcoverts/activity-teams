<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Models\Booking;
use App\Models\Comment;
use App\Models\Task;

/**
 * Where `/m` sends someone after a comment write. Bookings and tasks stay in the app;
 * any other commentable leaves for the full site until that screen exists.
 */
final class CommentableDestination
{
    /**
     * @param  array<string, string>  $query
     */
    public static function afterWrite(Comment $comment, array $query = []): string
    {
        $commentable = $comment->commentable;

        if ($commentable instanceof Booking) {
            $url = route('mobile.booking', $commentable);

            $url = $query === [] ? $url : $url.'?'.http_build_query($query);

            return $url.'#comment-'.$comment->getKey();
        }

        if ($commentable instanceof Task) {
            $url = route('mobile.task', $commentable);

            $url = $query === [] ? $url : $url.'?'.http_build_query($query);

            return $url.'#comment-'.$comment->getKey();
        }

        $full = $comment->url();

        return $full === null
            ? route('mobile.home')
            : MobileUrl::fullSite($full);
    }
}
