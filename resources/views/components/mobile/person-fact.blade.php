@props([
    'label',
    'name',
    'avatarUrl' => null,
    'definition' => false,
])

@php
    $person = filled($avatarUrl);
@endphp

@if ($definition)
    <div {{ $attributes }}>
        <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
        <dd class="mt-2 flex items-center gap-2">
            @if ($person)
                <img src="{{ $avatarUrl }}" alt=""
                    class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800"
                    width="32" height="32">
            @endif
            <span class="min-w-0">{{ $name }}{{ $slot }}</span>
        </dd>
    </div>
@else
    <div {{ $attributes->class(['text-sm text-zinc-700 dark:text-zinc-300']) }}>
        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
            {{ $label }}
        </p>
        <div class="mt-2 flex items-center gap-2">
            @if ($person)
                <img src="{{ $avatarUrl }}" alt=""
                    class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800"
                    width="32" height="32">
            @endif
            <p class="min-w-0">{{ $name }}{{ $slot }}</p>
        </div>
    </div>
@endif
