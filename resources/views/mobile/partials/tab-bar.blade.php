@php
    $viewer = ($offline ?? false) ? null : auth()->user();
    $unreadInbox = $viewer instanceof \App\Models\User ? $viewer->unreadNotifications()->count() : 0;
    $unreadInboxLabel = $unreadInbox > 0
        ? trans_choice(':count unread notification|:count unread notifications', $unreadInbox, ['count' => $unreadInbox])
        : null;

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
            'prefetch' => 'menu',
        ],
    ];
@endphp

<nav class="mobile-tab-bar fixed inset-x-0 bottom-0 z-20 border-t border-zinc-950/5 bg-white pb-[env(safe-area-inset-bottom)] dark:border-white/10 dark:bg-zinc-900"
    aria-label="{{ __('Primary') }}" data-mobile-tab-bar>
    <ul class="mx-auto grid max-w-lg grid-cols-4 px-1 pt-1">
        @foreach ($items as $item)
            @php
                $active = ($tab ?? null) === $item['key'];
            @endphp
            <li>
                <a href="{{ route($item['route']) }}" data-mobile-nav="tab" data-mobile-tab
                    data-selected="{{ $active ? 'true' : 'false' }}"
                    @if ($item['key'] === 'inbox') data-mobile-inbox-tab @endif
                    @if (filled($item['prefetch'] ?? null)) data-mobile-prefetch="{{ $item['prefetch'] }}" @endif
                    class="group flex flex-col items-center gap-0.5 px-1 py-2 text-xs text-zinc-500 transition-colors duration-150 active:scale-95 data-[selected=true]:font-semibold data-[selected=true]:text-sky-600 dark:text-zinc-400 dark:data-[selected=true]:text-sky-400"
                    @if ($active) aria-current="page" @endif
                    @if ($item['key'] === 'inbox' && filled($unreadInboxLabel)) aria-label="{{ __('Inbox') }} ({{ $unreadInboxLabel }})" @endif>
                    <span class="relative inline-flex">
                        <x-dynamic-component :component="$item['icon']" class="size-6 group-data-[selected=true]:hidden" />
                        <x-dynamic-component :component="$item['iconActive']" class="hidden size-6 group-data-[selected=true]:block" />
                        @if ($item['key'] === 'inbox')
                            <span data-mobile-inbox-badge data-count="{{ $unreadInbox }}"
                                @if ($unreadInbox === 0) hidden @endif
                                class="absolute -end-2 -top-1 min-w-4 rounded-full bg-sky-600 px-1 text-center text-xs font-semibold leading-4 text-white dark:bg-sky-500"
                                aria-hidden="true">{{ $unreadInbox > 0 ? $unreadInbox : '' }}</span>
                        @endif
                    </span>
                    <span>{{ $item['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
