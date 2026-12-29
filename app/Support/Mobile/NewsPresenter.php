<?php

namespace App\Support\Mobile;

use App\Models\NewsPost;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * JSON + view payload for `/m/news` and `/m/news/{post}`: live posts for the viewer's teams.
 */
final readonly class NewsPresenter
{
    public const int PER_PAGE = 20;

    public function __construct(public User $viewer) {}

    /**
     * @return LengthAwarePaginator<int, NewsPost>
     */
    public function paginate(): LengthAwarePaginator
    {
        return NewsPost::with(['team', 'author'])
            ->forUser($this->viewer)
            ->live()
            ->latest('published_at')
            ->paginate(self::PER_PAGE);
    }

    /**
     * @param  LengthAwarePaginator<int, NewsPost>  $posts
     * @return array{posts: list<array<string, mixed>>, next_page_url: ?string}
     */
    public function list(LengthAwarePaginator $posts): array
    {
        $unreadIds = $this->viewer->unreadNotifications()
            ->where('data->subject_type', NewsPost::class)
            ->whereIn('data->subject_id', $posts->getCollection()->modelKeys())
            ->pluck('data')
            ->map(fn (mixed $data): mixed => is_array($data) ? ($data['subject_id'] ?? null) : null)
            ->filter(fn (mixed $id): bool => is_string($id))
            ->values()
            ->all();

        return [
            'posts' => $posts->getCollection()
                ->map(fn (NewsPost $post): array => [
                    ...$this->summary($post),
                    'excerpt' => $post->excerpt(),
                    'is_new' => in_array((string) $post->getKey(), $unreadIds, true),
                ])
                ->values()
                ->all(),
            'next_page_url' => $posts->nextPageUrl(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function one(NewsPost $post): array
    {
        return [
            ...$this->summary($post),
            'share' => [
                'title' => (string) $post->title,
                'url' => $post->memberUrl(),
            ],
            'body_html' => MobileUrl::rewriteHtml(Str::markdown((string) $post->body, [
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ])),
        ];
    }

    /**
     * @return array{id: string, title: string, url: string, byline: string, team_name: ?string, team_color: mixed}
     */
    private function summary(NewsPost $post): array
    {
        return [
            'id' => (string) $post->getKey(),
            'title' => (string) $post->title,
            'url' => self::url($post),
            'byline' => self::byline($post, $this->viewer),
            'team_name' => $post->team?->name,
            'team_color' => $post->team?->brandColor()->getColor(),
        ];
    }

    public static function url(NewsPost $post): string
    {
        $post->loadMissing('team');

        return route('mobile.news.show', [$post->team, $post]);
    }

    public static function byline(NewsPost $post, User $viewer): string
    {
        $publishedAt = $post->published_at?->timezone($viewer->timezoneName());

        return implode(' · ', array_filter([
            $post->author?->name ? __('By :author', ['author' => $post->author->name]) : null,
            $publishedAt ? __('Posted :when', ['when' => $publishedAt->diffForHumans()]) : null,
        ]));
    }
}
