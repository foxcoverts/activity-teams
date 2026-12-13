<details
    class="group/qual overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <summary
        class="flex cursor-pointer list-none items-start gap-2 px-3 py-3 text-sm marker:content-none [&::-webkit-details-marker]:hidden">
        <span class="min-w-0 flex-1 space-y-0.5">
            <span class="block font-medium text-slate-900 dark:text-slate-100">
                {{ $qualification['type'] }} — {{ $qualification['summary'] }}
            </span>
            @if (filled($qualification['expires']))
                <span class="block text-xs {{ $qualification['expires_class'] }}">
                    {{ $qualification['expires_label'] ?? __('Expires') }} {{ $qualification['expires'] }}
                </span>
            @endif
        </span>
        <x-heroicon-o-chevron-right
            class="mt-0.5 size-5 shrink-0 text-slate-400 transition-transform group-open/qual:rotate-90 dark:text-slate-500" />
    </summary>
    <dl class="space-y-2 border-t border-slate-200 px-3 py-3 text-sm dark:border-slate-800">
        @foreach ($qualification['fields'] as $field)
            <div>
                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ $field['label'] }}</dt>
                <dd class="text-slate-900 dark:text-slate-100">{{ $field['value'] }}</dd>
            </div>
        @endforeach
    </dl>
</details>
