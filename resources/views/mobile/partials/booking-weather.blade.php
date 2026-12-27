@php
    /** @var array{days: list<array<string, mixed>>, attribution_url: string, attribution_label: string} $weather */
@endphp

<div class="space-y-1 text-sm text-zinc-700 dark:text-zinc-300" data-mobile-weather>
    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
        {{ __('Weather') }}
    </p>
    <ul class="space-y-1">
        @foreach ($weather['days'] as $day)
            <li class="flex items-center gap-2">
                @if (filled($day['day_label'] ?? null))
                    <span class="w-20 shrink-0 text-zinc-500 dark:text-zinc-400">{{ $day['day_label'] }}</span>
                @endif
                @include('mobile.partials.enum-icon', [
                    'icon' => $day['icon'],
                    'label' => $day['condition_label'],
                    'color' => $day['color'] ?? null,
                ])
                <span>{{ $day['temperature'] }}</span>
            </li>
        @endforeach
    </ul>
    <p class="text-xs text-zinc-500 dark:text-zinc-400">
        {{ __('Weather data by') }}
        <a href="{{ $weather['attribution_url'] }}" target="_blank" rel="noopener noreferrer"
            class="underline hover:no-underline">{{ $weather['attribution_label'] }}</a>
    </p>
</div>
