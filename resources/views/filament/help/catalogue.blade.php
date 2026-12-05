@php
    use Filament\Support\Icons\Heroicon;
@endphp

<div class="space-y-6">
    @if (count($unplayed) > 0 || count($played) > 0)
        <div class="space-y-3">
            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('On this page') }}</h3>
            <ul class="space-y-2">
                @foreach ($unplayed as $tour)
                    @php
                        $canResume = ($dormantTourKey ?? null) === $tour['key']
                            && (int) ($this->dormantStepIndex ?? 0) > 0;
                        $available = $tour['available'] ?? true;
                        $recoveryUrl = $tour['recoveryUrl'] ?? null;
                        $viewUrl = \App\Filament\Help\HelpResource::getUrl('view', ['record' => $tour['key']]);
                    @endphp
                    <li
                        class="flex flex-col gap-2 rounded-xl bg-gray-50 px-4 py-3 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <a
                                href="{{ $viewUrl }}"
                                class="flex min-w-0 items-center gap-2.5 text-sm font-medium text-gray-950 hover:underline dark:text-white"
                            >
                                @if ($available)
                                    <x-filament::icon
                                        :icon="Heroicon::OutlinedPlayCircle"
                                        class="size-5 shrink-0 text-primary-600 dark:text-primary-400"
                                    />
                                @else
                                    <x-filament::icon
                                        :icon="Heroicon::OutlinedPauseCircle"
                                        class="size-5 shrink-0 text-gray-400 dark:text-gray-500"
                                    />
                                @endif
                                <span class="truncate">{{ $tour['label'] }}</span>
                            </a>
                            <div class="flex flex-wrap gap-2">
                                @if (! $available && filled($recoveryUrl))
                                    <x-filament::button size="sm" color="gray" tag="a" :href="$recoveryUrl">
                                        {{ $tour['recoveryLabel'] ?? __('Open page') }}
                                    </x-filament::button>
                                @endif
                                @if ($canResume)
                                    <x-filament::button
                                        size="sm"
                                        :disabled="! $available"
                                        wire:click="resumeTour({{ \Illuminate\Support\Js::from($tour['key']) }}, {{ (int) $this->dormantStepIndex }}, {{ \Illuminate\Support\Js::from($this->pageClass ?? null) }})"
                                    >
                                        {{ __('Resume') }}
                                    </x-filament::button>
                                @else
                                    <x-filament::button
                                        size="sm"
                                        color="gray"
                                        :disabled="! $available"
                                        wire:click="startTour({{ \Illuminate\Support\Js::from($tour['key']) }})"
                                    >
                                        {{ __('Start') }}
                                    </x-filament::button>
                                @endif
                                <x-filament::button size="sm" color="gray"
                                    wire:click="dismissTour({{ \Illuminate\Support\Js::from($tour['key']) }})">
                                    {{ __('Dismiss') }}
                                </x-filament::button>
                            </div>
                        </div>
                        @if ($canResume)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ __('You left this walkthrough unfinished.') }}
                            </p>
                        @elseif (! $available)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $tour['unavailableHint'] ?? __('Not available on this page') }}
                            </p>
                        @endif
                    </li>
                @endforeach
                @foreach ($played as $tour)
                    @php
                        $canResume = ($dormantTourKey ?? null) === $tour['key']
                            && (int) ($this->dormantStepIndex ?? 0) > 0;
                        $available = $tour['available'] ?? true;
                        $recoveryUrl = $tour['recoveryUrl'] ?? null;
                        $viewUrl = \App\Filament\Help\HelpResource::getUrl('view', ['record' => $tour['key']]);
                    @endphp
                    <li
                        class="flex flex-col gap-2 rounded-xl bg-gray-50 px-4 py-3 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <a
                                href="{{ $viewUrl }}"
                                class="flex min-w-0 items-center gap-2.5 text-sm font-medium text-gray-950 hover:underline dark:text-white"
                            >
                                <x-filament::icon
                                    :icon="Heroicon::OutlinedCheckCircle"
                                    class="size-5 shrink-0 text-gray-400 dark:text-gray-500"
                                />
                                <span class="truncate">{{ $tour['label'] }}</span>
                            </a>
                            <div class="flex flex-wrap gap-2">
                                @if (! $available && filled($recoveryUrl))
                                    <x-filament::button size="sm" color="gray" tag="a" :href="$recoveryUrl">
                                        {{ $tour['recoveryLabel'] ?? __('Open page') }}
                                    </x-filament::button>
                                @endif
                                @if ($canResume)
                                    <x-filament::button
                                        size="sm"
                                        :disabled="! $available"
                                        wire:click="resumeTour({{ \Illuminate\Support\Js::from($tour['key']) }}, {{ (int) $this->dormantStepIndex }}, {{ \Illuminate\Support\Js::from($this->pageClass ?? null) }})"
                                    >
                                        {{ __('Resume') }}
                                    </x-filament::button>
                                @else
                                    <x-filament::button
                                        size="sm"
                                        color="gray"
                                        :disabled="! $available"
                                        wire:click="replayTour({{ \Illuminate\Support\Js::from($tour['key']) }})"
                                    >
                                        {{ __('Replay') }}
                                    </x-filament::button>
                                @endif
                            </div>
                        </div>
                        @if ($canResume)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ __('You left this walkthrough unfinished.') }}
                            </p>
                        @elseif (! $available)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $tour['unavailableHint'] ?? __('Not available on this page') }}
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (count($other) > 0)
        <div class="space-y-3">
            @if (count($unplayed) > 0 || count($played) > 0)
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Other pages') }}</h3>
            @endif
            <ul class="space-y-2">
                @foreach ($other as $tour)
                    @php
                        $available = $tour['available'] ?? true;
                        $openUrl = $available
                            ? ($tour['url'] ?? null)
                            : ($tour['recoveryUrl'] ?? $tour['url'] ?? null);
                        $viewUrl = \App\Filament\Help\HelpResource::getUrl('view', ['record' => $tour['key']]);
                    @endphp
                    <li
                        class="flex flex-col gap-2 rounded-xl bg-gray-50 px-4 py-3 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <a
                                href="{{ $viewUrl }}"
                                class="flex min-w-0 items-center gap-2.5 text-sm font-medium text-gray-950 hover:underline dark:text-white"
                            >
                                @if ($tour['finished'])
                                    <x-filament::icon
                                        :icon="Heroicon::OutlinedCheckCircle"
                                        class="size-5 shrink-0 text-gray-400 dark:text-gray-500"
                                    />
                                @elseif ($available)
                                    <x-filament::icon
                                        :icon="Heroicon::OutlinedPlayCircle"
                                        class="size-5 shrink-0 text-primary-600 dark:text-primary-400"
                                    />
                                @else
                                    <x-filament::icon
                                        :icon="Heroicon::OutlinedPauseCircle"
                                        class="size-5 shrink-0 text-gray-400 dark:text-gray-500"
                                    />
                                @endif
                                <span class="truncate">{{ $tour['label'] }}</span>
                            </a>
                            <div class="flex flex-wrap gap-2">
                                @if (filled($openUrl))
                                    <x-filament::button size="sm" color="gray" tag="a" :href="$openUrl">
                                        {{ $available
                                            ? __('Open page')
                                            : ($tour['recoveryLabel'] ?? __('Open page')) }}
                                    </x-filament::button>
                                @endif
                                <x-filament::button
                                    size="sm"
                                    color="gray"
                                    :disabled="! $available"
                                    wire:click="replayTour({{ \Illuminate\Support\Js::from($tour['key']) }})"
                                >
                                    {{ $tour['finished'] ? __('Replay') : __('Start') }}
                                </x-filament::button>
                            </div>
                        </div>
                        @unless ($available)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $tour['unavailableHint'] ?? __('Not available on this page') }}
                            </p>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (count($unplayed) === 0 && count($played) === 0 && count($other) === 0)
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No tours are available yet.') }}</p>
    @endif

    <div
        class="border-t border-gray-200 pt-4 dark:border-white/10"
        data-tour="member.help.auto-start"
    >
        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model.live="toursAutoStart"
                class="mt-1 rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-900" />
            <span>
                <span class="block text-sm font-medium text-gray-950 dark:text-white">{{ __('Automatically start tours') }}</span>
                <span class="block text-sm text-gray-500 dark:text-gray-400">
                    {{ __('When enabled, a new tour may start the first time you open a matching page.') }}
                </span>
            </span>
        </label>
    </div>
</div>
