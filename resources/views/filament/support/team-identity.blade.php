@props([
    'team',
    'size' => 20,
])

@php
    $avatarUrl = $team->getFilamentAvatarUrl();
@endphp

<span {{ $attributes->class(['fi-team-identity inline-flex items-center gap-1.5']) }}>
    @if (filled($avatarUrl))
        <img src="{{ $avatarUrl }}" alt="" width="{{ $size }}" height="{{ $size }}"
            class="shrink-0 rounded-md" style="height: {{ $size }}px; width: {{ $size }}px" />
    @endif
    <span class="fi-team-identity-name">{{ $team->name }}</span>
</span>
