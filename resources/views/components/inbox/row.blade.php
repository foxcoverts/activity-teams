@props([
    'notification',
    'actor' => null,
    'url' => null,
    'showActions' => false,
    'chrome' => 'card',
])

@php
    use Filament\Support\Icons\Heroicon;

    $unread = $notification->read_at === null;
    $title = $notification->title();
    $context = $notification->context();
    $body = $notification->body();
    $icon = $notification->icon() ?? Heroicon::OutlinedBell;
    $href = $url ?? $notification->destinationUrl();
    $timezone = auth()->user()?->timezone ?? config('app.timezone');
    $when = $notification->created_at?->timezone($timezone)->diffForHumans();
    $whenAbsolute = $notification->created_at?->timezone($timezone)->format('j M Y, H:i');
    $markReadLabel = __('Mark read');
    $iconShell = [
        'relative inline-flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-full',
        'bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-300' => $chrome === 'card',
        'bg-gray-100/80 text-gray-500 dark:bg-white/10 dark:text-gray-300' => $chrome === 'plain',
    ];
@endphp

<div {{ $attributes->class([
    'flex gap-3',
    'rounded-xl px-3 py-3 ring-1 ring-gray-950/5 dark:ring-white/10' => $chrome === 'card',
    'bg-white dark:bg-gray-900' => $chrome === 'card' && $unread,
    'bg-gray-50 dark:bg-white/5' => $chrome === 'card' && ! $unread,
    'py-1' => $chrome === 'plain',
]) }}>
    <div class="relative mt-0.5 size-9 shrink-0">
        @if ($unread)
            <button
                type="button"
                @class([
                    ...$iconShell,
                    'focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:focus-visible:ring-primary-400',
                ])
                wire:click="markRead('{{ $notification->getKey() }}')"
                wire:loading.attr="disabled"
                title="{{ $markReadLabel }}"
                aria-label="{{ $markReadLabel }}"
            >
                @if ($actor)
                    <x-filament::avatar
                        :src="$actor->getFilamentAvatarUrl()"
                        :alt="$actor->name"
                        size="md"
                        class="size-9"
                    />
                @else
                    <x-filament::icon :icon="$icon" class="h-5 w-5" />
                @endif
            </button>
            <span
                class="pointer-events-none absolute top-0 right-0 z-10 size-2.5 translate-x-px -translate-y-px rounded-full bg-primary-600 ring-2 ring-white dark:bg-primary-400 dark:ring-gray-900"
                aria-hidden="true"
            ></span>
        @elseif ($actor)
            <div @class($iconShell)>
                <x-filament::avatar
                    :src="$actor->getFilamentAvatarUrl()"
                    :alt="$actor->name"
                    size="md"
                    class="size-9"
                />
            </div>
        @else
            <div @class($iconShell)>
                <x-filament::icon :icon="$icon" class="h-5 w-5" />
            </div>
        @endif
    </div>

    <div class="min-w-0 flex-1">
        <div class="min-w-0">
            @if (filled($href))
                <a href="{{ $href }}" @class([
                    'text-sm hover:underline',
                    'font-bold' => $unread,
                    'font-semibold' => ! $unread,
                ])>
                    {{ $title }}
                </a>
            @else
                <p @class([
                    'text-sm',
                    'font-bold' => $unread,
                    'font-semibold' => ! $unread,
                ])>{{ $title }}</p>
            @endif
        </div>

        @if (filled($context) && $context !== $title)
            <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-300">{{ $context }}</p>
        @endif

        @if (filled($body) && $body !== $title)
            <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-300">{{ $body }}</p>
        @endif

        @if (filled($when))
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400" title="{{ $whenAbsolute }}">{{ $when }}</p>
        @endif

        @if ($showActions)
            <div class="mt-2 flex flex-wrap items-center gap-2">
                {{ $actions ?? '' }}
            </div>
        @endif
    </div>
</div>
