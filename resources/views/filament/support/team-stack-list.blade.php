@props([
    'teams' => [],
])

@if (count($teams) === 0)
    <p class="text-sm text-gray-500 dark:text-gray-400">-</p>
@else
    <ul class="invite-list">
        @foreach ($teams as $team)
            <li class="invite-row">
                <div class="invite-person">
                    @include('filament.support.team-identity', [
                        'team' => $team,
                        'size' => 24,
                    ])
                </div>
            </li>
        @endforeach
    </ul>
@endif
