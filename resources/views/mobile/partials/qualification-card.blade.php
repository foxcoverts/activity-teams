<details
    class="group/qual overflow-hidden rounded-xl border border-zinc-950/5 bg-white dark:border-white/10 dark:bg-zinc-900">
    <summary
        class="flex cursor-pointer list-none items-start gap-2 px-3 py-3 text-sm marker:content-none [&::-webkit-details-marker]:hidden">
        <span class="min-w-0 flex-1 space-y-0.5">
            <span class="block font-medium text-zinc-950 dark:text-white">
                {{ $qualification['type'] }} — {{ $qualification['summary'] }}
            </span>
            @if (filled($qualification['expires']))
                <span class="block text-xs {{ $qualification['expires_class'] }}">
                    {{ $qualification['expires_label'] ?? __('Expires') }} {{ $qualification['expires'] }}
                </span>
            @endif
        </span>
        <x-heroicon-o-chevron-right
            class="mt-0.5 size-5 shrink-0 text-zinc-400 transition-transform group-open/qual:rotate-90 dark:text-zinc-500" />
    </summary>
    <dl class="space-y-2 border-t border-zinc-200 px-3 py-3 text-sm dark:border-white/10">
        @foreach ($qualification['fields'] as $field)
            <div>
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $field['label'] }}</dt>
                <dd class="text-zinc-950 dark:text-white">{{ $field['value'] }}</dd>
            </div>
        @endforeach
    </dl>
</details>
