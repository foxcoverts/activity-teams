<x-mail::message>
{{ $intro }}

@foreach ($lines as $line)
- {{ $line }}
@endforeach

@if ($basketUrl)
<x-mail::button :url="$basketUrl">
{{ __('Open basket') }}
</x-mail::button>
@endif

{{ __('Thanks') }},<br>
{{ config('app.name') }}
</x-mail::message>
