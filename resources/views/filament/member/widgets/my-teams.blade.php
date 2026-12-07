@php
    /** @var \Illuminate\Support\Collection<int, array{team: \App\Models\Team, role: ?\App\Enums\MembershipRole, url: string}> $teams */
    $tourOpenTeamId = $teams->isNotEmpty() ? $teams->first()['team']->getKey() : null;
@endphp

<x-filament-widgets::widget :class="!$failed && $teams->isEmpty() ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif ($teams->isNotEmpty())
        <div {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.my-teams')) }}>
            <h2 class="mb-3 text-sm font-semibold text-gray-500 dark:text-gray-400">{{ __('My Teams') }}</h2>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($teams as $item)
                    @php
                        $team = $item['team'];
                        $role = $item['role'];
                        $tourOpen = $tourOpenTeamId !== null && $team->getKey() === $tourOpenTeamId;
                    @endphp
                    <a
                        href="{{ $item['url'] }}"
                        {{ (new \Illuminate\View\ComponentAttributeBag($tourOpen ? \App\Tours\TourTarget::attributes('member.dashboard.team-open') : []))->class([
                            'flex items-center gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 transition hover:bg-gray-50 dark:bg-gray-900 dark:ring-white/10 dark:hover:bg-white/5',
                        ]) }}>
                        <img
                            src="{{ $team->getFilamentAvatarUrl() }}"
                            alt=""
                            class="size-10 shrink-0 rounded-lg object-cover"
                        />
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium text-gray-950 dark:text-white">{{ $team->name }}</div>
                            @if ($role)
                                <div class="mt-1">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full bg-color-50 px-2.5 py-1 text-sm text-color-600 dark:bg-color-400/10 dark:text-color-400"
                                        @style([
                                            \Filament\Support\get_color_css_variables(
                                                $role->getColor(),
                                                shades: [50, 400, 600],
                                            ),
                                        ])
                                    >
                                        <x-filament::icon :icon="$role->getIcon()" class="size-4" />{{ $role->getLabel() }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</x-filament-widgets::widget>
