@php
    $items = [
        [
            'key' => 'home',
            'label' => __('Home'),
            'route' => 'mobile.home',
            'icon' => 'heroicon-o-home',
            'iconActive' => 'heroicon-s-home',
        ],
        [
            'key' => 'bookings',
            'label' => __('Bookings'),
            'route' => 'mobile.bookings',
            'icon' => 'heroicon-o-calendar-days',
            'iconActive' => 'heroicon-s-calendar-days',
        ],
        [
            'key' => 'inbox',
            'label' => __('Inbox'),
            'route' => 'mobile.inbox',
            'icon' => 'heroicon-o-inbox',
            'iconActive' => 'heroicon-s-inbox',
        ],
        [
            'key' => 'more',
            'label' => __('More'),
            'route' => 'mobile.more',
            'icon' => 'heroicon-o-ellipsis-horizontal-circle',
            'iconActive' => 'heroicon-s-ellipsis-horizontal-circle',
        ],
    ];
@endphp

<nav class="mobile-tab-bar fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur dark:border-slate-800 dark:bg-slate-950/95"
    aria-label="{{ __('Primary') }}">
    <ul class="mx-auto flex max-w-lg items-stretch justify-around px-1 pt-1">
        @foreach ($items as $item)
            @php
                $active = ($tab ?? null) === $item['key'];
            @endphp
            <li class="flex-1">
                <a href="{{ route($item['route']) }}" data-mobile-nav="tab"
                    class="flex flex-col items-center gap-0.5 px-1 py-2 text-xs transition-colors duration-150 active:scale-95 {{ $active ? 'font-semibold text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}"
                    @if ($active) aria-current="page" @endif>
                    <x-dynamic-component :component="$active ? $item['iconActive'] : $item['icon']" class="size-6" />
                    <span>{{ $item['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>

