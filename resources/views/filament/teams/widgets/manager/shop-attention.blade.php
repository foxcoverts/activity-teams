<x-filament-widgets::widget>
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif (count($items) > 0)
        <x-filament::section :heading="$heading" :icon="$icon" :icon-color="$iconColor">
            <x-slot name="afterHeader">
                {{ $this->shopSummaryHelpAction }}
            </x-slot>

            <div
                {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('teams.merchandise.shop-attention')) }}
                class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6"
            >
                @foreach ($items as $item)
                    @php
                        $actionable = (bool) ($item['actionable'] ?? false);
                        $color = $item['color'] ?? \App\Support\Palette::neutral();
                        $css = $actionable
                            ? \Filament\Support\get_color_css_variables($color, shades: [50, 100, 400, 600, 700, 800])
                            : null;
                        $linkTour = ($item['key'] ?? null) === 'new_orders'
                            ? \App\Tours\TourTarget::attributes('teams.merchandise.shop-attention-new-orders')
                            : [];
                    @endphp
                    <a href="{{ $item['href'] }}"
                        {{ new \Illuminate\View\ComponentAttributeBag($linkTour) }}
                        @style([$css => $actionable])
                        @class([
                            'flex h-full flex-col group rounded-xl p-4',
                            'bg-color-50 ring-1 ring-color-600/25 hover:bg-color-100 hover:ring-color-600/40 active:bg-color-50 active:ring-color-600/25 dark:bg-color-400/10 dark:ring-color-400/30 dark:hover:bg-color-400/20 dark:hover:ring-color-400/45 dark:active:bg-color-400/10 dark:active:ring-color-400/30' => $actionable,
                            'bg-gray-50 ring-1 ring-gray-950/5 hover:bg-gray-100 active:bg-gray-50 dark:bg-white/5 dark:ring-white/10 dark:hover:bg-white/10 dark:active:bg-white/5' => ! $actionable,
                        ])>
                        @if ($actionable)
                            <span
                                class="block text-sm font-medium text-custom-600 dark:text-custom-400 group-hover:text-custom-800 dark:group-hover:text-custom-200 group-active:text-custom-600 dark:group-active:text-custom-400">{{ $item['label'] }}</span>
                            <span
                                class="mt-auto block pt-1 text-2xl font-semibold text-custom-700 dark:text-custom-300 group-hover:text-custom-800 dark:group-hover:text-custom-200 group-active:text-custom-700 dark:group-active:text-custom-300">
                                {{ number_format($item['value']) }}
                            </span>
                        @else
                            <span
                                class="block text-sm font-medium text-gray-500 dark:text-gray-400 group-hover:text-gray-950 dark:group-hover:text-white">{{ $item['label'] }}</span>
                            <span class="mt-auto block pt-1 text-2xl font-semibold text-gray-950 dark:text-white">
                                {{ number_format($item['value']) }}
                            </span>
                        @endif
                    </a>
                @endforeach
            </div>
        </x-filament::section>
        <x-filament-actions::modals />
    @endif
</x-filament-widgets::widget>
