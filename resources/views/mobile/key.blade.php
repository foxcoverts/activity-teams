<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    <div class="space-y-6">
        <section class="space-y-3 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
            <h2 class="flex items-center gap-2 text-sm font-semibold text-zinc-950 dark:text-white">
                <x-heroicon-o-lock-closed class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                {{ __('Unlocks') }}
            </h2>
            @if ($key['unlocks'] === [])
                <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('This key opens no locks.') }}</p>
            @else
                <ul class="space-y-1.5 text-sm text-zinc-700 dark:text-zinc-300" data-mobile-key-unlocks>
                    @foreach ($key['unlocks'] as $unlock)
                        <li>{{ $unlock }}</li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($key['pass']['can_pass'])
            <section class="space-y-3 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900"
                data-mobile-key-pass>
                <h2 class="flex items-center gap-2 text-sm font-semibold text-zinc-950 dark:text-white">
                    <x-heroicon-o-arrows-right-left class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                    {{ __('Pass key') }}
                </h2>
                <form method="post" action="{{ $key['pass']['url'] }}" class="space-y-3">
                    @csrf
                    <x-mobile.select name="holder_id" :label="__('Pass to')" :options="$key['pass']['options']"
                        :selected="old('holder_id')" :placeholder="__('Choose who has it next')" searchable />
                    <button type="submit"
                        class="flex w-full items-center justify-center rounded-xl bg-sky-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-sky-500 disabled:opacity-60">
                        {{ __('Pass key') }}
                    </button>
                </form>
            </section>
        @endif
    </div>
</x-mobile.layout>
