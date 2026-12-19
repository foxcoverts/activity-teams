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
        'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300' => $style === null,
    ])->style($style ?? []) }}>
    {{ $slot }}
</span>
