@props([
    'as' => 'button',
    'icon' => 'heroicon-o-chevron-right',
    'iconClass' => 'text-zinc-400 dark:text-zinc-500',
])

<li>
    <{{ $as }} @if ($as === 'button') type="{{ $attributes->get('type', 'button') }}" @endif
        {{ $attributes->except('type')->class('flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm font-medium transition-colors hover:bg-zinc-50 aria-disabled:pointer-events-none aria-disabled:opacity-50 dark:hover:bg-white/5') }}>
        <span data-mobile-sheet-label>{{ $slot }}</span>
        @if ($icon instanceof \BackedEnum)
            <x-filament::icon :icon="$icon" @class(['size-5 shrink-0', $iconClass]) />
        @else
            <x-dynamic-component :component="$icon" @class(['size-4 shrink-0', $iconClass]) />
        @endif
    </{{ $as }}>
</li>
