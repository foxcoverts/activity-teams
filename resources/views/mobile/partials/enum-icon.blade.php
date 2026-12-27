@props([
    'icon',
    'label',
    'color' => null,
])

@php
    $style = \App\Support\Mobile\ChipTone::style(is_array($color) ? $color : null);
@endphp

@if (filled($icon) && filled($label))
    <span
        {{ $attributes->class(['mobile-enum-icon inline-flex shrink-0']) }}
        title="{{ $label }}"
        @if (filled($style)) style="{{ $style }}" @endif
    >
        <x-filament::icon :icon="$icon" class="size-4" />
        <span class="sr-only">{{ $label }}</span>
    </span>
@endif
