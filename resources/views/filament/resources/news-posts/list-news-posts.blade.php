@php
    use Filament\Facades\Filament;
    use App\Filament\Teams\Resources\NewsPosts\Pages\ListNewsPosts as ListTeamsNewsPosts;

    $table = $this->getTable();
    $activeFiltersCount = $table->getActiveFiltersCount();
    $filterCount = collect($table->getFilters())->filter(fn($filter) => !$filter->isHidden())->count();

    $filtersApplyAction = $table->getFiltersApplyAction();
    $filtersResetAction = $table->getFiltersResetAction();
    $filtersForm = $table->getFiltersForm();

    $tenant = Filament::getTenant();
    $records = $this->getTableRecords();
@endphp
<x-filament-panels::page>

    @if ($filterCount)
        <x-filament::section collapsible collapsed>
            <x-slot name="heading">
                {{ __('Filters') }}
                @if ($activeFiltersCount)
                    <x-filament::badge size="sm">
                        {{ $activeFiltersCount }}
                    </x-filament::badge>
                @endif
            </x-slot>
            <x-slot name="footer">
                <div class="flex justify-between gap-4">
                    {{ $filtersApplyAction }}
                    @if ($activeFiltersCount)
                        {{ $filtersResetAction }}
                    @endif
                </div>
            </x-slot>

            {{ $filtersForm }}
        </x-filament::section>
    @endif

    <div class="space-y-6">
        @forelse ($records as $post)
            @php
                $url = $this->getResource()::getUrl('view', ['record' => $post], panel: 'teams', tenant: $post->team);
            @endphp

            <article>
                <x-filament::section>
                    <x-slot name="heading">
                        <div class="grid gap-y-1 leading-none">
                            <a href="{{ $url }}" class="text-xl font-semibold leading-snug hover:underline">{{ $post->title }}</a>

                            <div class="flex items-center justify-between gap-3">
                                @include('filament.resources.news-posts.byline', ['post' => $post])

                                @if (is_null($tenant) && $post->team)
                                    <a href="{{ $this->teamNewsUrl($post) }}"
                                        class="inline-flex items-center text-sm font-semibold text-gray-950 dark:text-white">
                                        @include('filament.support.team-identity', ['team' => $post->team, 'size' => 32])
                                    </a>
                                @elseif (auth()->user()->can('update', $post))
                                    <x-filament::badge :color="$post->getStatus()->getColor()" :icon="$post->getStatus()->getIcon()">
                                        {{ $post->getStatus()->getLabel() }}
                                    </x-filament::badge>
                                @endif
                            </div>
                        </div>
                    </x-slot>

                    <p>{{ $post->excerpt() }}</p>
                    <x-filament::link :href="$url">
                        {{ __('Read more...') }}
                    </x-filament::link>
                </x-filament::section>
            </article>
        @empty
            <x-filament::section>
                <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('No news has been published yet.') }}</p>
            </x-filament::section>
        @endforelse

        <x-filament::pagination :paginator="$records" />

    </div>

</x-filament-panels::page>
