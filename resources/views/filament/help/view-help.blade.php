@php
    use Filament\Support\Icons\Heroicon;

    $tour = $this->tourViewData();
    $available = $tour['available'] ?? true;
    $finished = $tour['finished'] ?? false;

    $icon = match (true) {
        $finished => Heroicon::OutlinedCheckCircle,
        $available => Heroicon::OutlinedPlayCircle,
        default => Heroicon::OutlinedPauseCircle,
    };

    $iconClass = match (true) {
        $finished => 'size-5 shrink-0 text-gray-400 dark:text-gray-500',
        $available => 'size-5 shrink-0 text-primary-600 dark:text-primary-400',
        default => 'size-5 shrink-0 text-gray-400 dark:text-gray-500',
    };

    $copy = match (true) {
        $finished => __('You have completed this walkthrough. Replay anytime.'),
        ! $available => $tour['unavailableHint'] ?? __('Not available on this page'),
        default => __('Start this walkthrough to learn how this part of the site works.'),
    };
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <div class="flex items-start gap-2.5">
            <x-filament::icon :icon="$icon" :class="$iconClass" />
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ $copy }}
            </p>
        </div>
    </x-filament::section>
</x-filament-panels::page>
