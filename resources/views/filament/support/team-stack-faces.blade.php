@props([
    'teams' => [],
    'overflow' => 0,
    'size' => 32,
    'ring' => 2,
    'overlap' => 2,
])

@php
    $height = "{$size}px";
@endphp

<div
    {{ $attributes->class([
        'fi-ta-image',
        'fi-inline',
        'fi-stacked',
        'fi-ta-team-stack-faces',
        "fi-ta-image-ring fi-ta-image-ring-{$ring}" => filled($ring),
        "fi-ta-image-overlap-{$overlap}" => filled($overlap),
    ]) }}
>
    @foreach ($teams as $team)
        <img
            src="{{ $team['avatar_url'] }}"
            alt="{{ $team['name'] }}"
            class="rounded-md"
            x-tooltip="{
                content: @js($team['name']),
                theme: $store.theme,
                allowHTML: false,
            }"
            style="height: {{ $height }}; width: {{ $height }}"
        />
    @endforeach

    @if ($overflow > 0)
        <div
            class="fi-ta-image-limited-remaining-text rounded-md"
            style="height: {{ $height }}; width: {{ $height }}"
            x-tooltip="{
                content: @js('+' . $overflow),
                theme: $store.theme,
                allowHTML: false,
            }"
        >
            +{{ $overflow }}
        </div>
    @endif
</div>
