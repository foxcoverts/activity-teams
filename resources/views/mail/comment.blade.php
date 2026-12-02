<x-mail::message>
# {{ __('New comment') }}

{{ __(':author commented on :activity.', [
    'author' => $author?->name ?? __('someone'),
    'activity' => $parentLabel,
]) }}

{{ $comment->body }}

<x-mail::button :url="$url">
{{ __('View comment') }}
</x-mail::button>

<x-mail.thanks :team="$comment->commentable?->team" />

<x-mail::preferences :url="$manageNotificationsUrl ?? null">
{{ $manageNotificationsLabel ?? '' }}
</x-mail::preferences>
</x-mail::message>
