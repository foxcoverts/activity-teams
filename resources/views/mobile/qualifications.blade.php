<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    <div class="space-y-6">
        @if ($qualifications['current'] === [] && $qualifications['expired'] === [])
            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('No qualifications recorded.') }}</p>
        @endif

        @foreach (['current' => __('Current'), 'expired' => __('Expired')] as $group => $heading)
            @if ($qualifications[$group] !== [])
                <section class="space-y-3" data-mobile-qualifications="{{ $group }}">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ $heading }}
                    </h2>
                    <div class="space-y-2">
                        @foreach ($qualifications[$group] as $qualification)
                            @include('mobile.partials.qualification-card', ['qualification' => $qualification])
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        <a href="{{ $filamentUrl }}"
            class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
            <span>{{ __('Open on full site') }}</span>
            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
        </a>
    </div>
</x-mobile.layout>
