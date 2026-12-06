<x-mail::message>
# {{ $greeting }}

{{ $intro }}

{{ $detail }}

<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

{{ $expiry }}

<x-mail.thanks :team="$team ?? null" />
</x-mail::message>
