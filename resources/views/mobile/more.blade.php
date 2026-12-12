<x-mobile.layout :title="$title" :tab="$tab">
    <ul class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 bg-white">
        @foreach ($rows as $row)
            <li>
                <a href="{{ $row['url'] }}"
                    class="flex items-center justify-between gap-3 px-4 py-3.5 text-sm font-medium text-slate-900 hover:bg-slate-50">
                    <span>{{ $row['label'] }}</span>
                    @if ($row['external'] ?? false)
                        <x-heroicon-o-arrow-right-start-on-rectangle class="size-5 shrink-0 text-slate-400" />
                    @else
                        <x-heroicon-o-chevron-right class="size-5 shrink-0 text-slate-400" />
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</x-mobile.layout>
