@props([
    'color' => null,
])

@php
    $style = \App\Support\Mobile\ChipTone::style(is_array($color) ? $color : null);
    $base = 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs';
@endphp

<span
    {{ $attributes->class([
        $base,
        'mobile-chip mobile-chip--tone' => $style !== null,
        'bg-zinc-100 text-zinc-700 dark:bg-white/10 dark:text-zinc-300' => $style === null,
    ])->style($style ?? []) }}>
    {{ $slot }}
</span>
