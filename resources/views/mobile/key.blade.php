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
                @if ($key['pass']['members'] !== [])
                    <form method="post" action="{{ $key['pass']['url'] }}" class="space-y-3" data-mobile-key-pass-member>
                        @csrf
                        <x-mobile.select name="holder_id" :label="__('Pass to')" :options="$key['pass']['members']"
                            :selected="old('holder_id')" :placeholder="__('Choose who has it next')" searchable />
                        <button type="submit"
                            class="flex w-full items-center justify-center rounded-xl bg-sky-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-sky-500 disabled:opacity-60">
                            {{ __('Pass key') }}
                        </button>
                    </form>
                @elseif ($errors->has('holder_id'))
                    <p class="text-sm text-red-600 dark:text-red-400">{{ $errors->first('holder_id') }}</p>
                @endif
                @if ($key['pass']['cupboard'] && session('mobile_key_cupboard_confirm'))
                    <div class="space-y-3 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/60 dark:bg-amber-950/30"
                        data-mobile-key-cupboard-confirm>
                        <div class="space-y-1">
                            <h3 class="text-sm font-semibold text-amber-950 dark:text-amber-100">{{ __('Return key to the cupboard?') }}</h3>
                            <p class="text-sm text-amber-900 dark:text-amber-100/90">{{ __('You will no longer hold it. Only a team manager can give it out again.') }}</p>
                        </div>
                        <div class="flex flex-col gap-2">
                            <form method="post" action="{{ $key['pass']['url'] }}">
                                @csrf
                                <input type="hidden" name="holder_id" value="{{ \App\Models\Key::CUPBOARD }}">
                                <input type="hidden" name="confirmed" value="1">
                                <button type="submit"
                                    class="flex w-full items-center justify-center rounded-xl bg-amber-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-amber-500 disabled:opacity-60">
                                    {{ __('Yes, return to cupboard') }}
                                </button>
                            </form>
                            <a href="{{ route('mobile.keys.show', $key['id']) }}" data-mobile-nav="back"
                                class="flex w-full items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                                {{ __('Cancel') }}
                            </a>
                        </div>
                    </div>
                @elseif ($key['pass']['cupboard'])
                    <form method="post" action="{{ $key['pass']['url'] }}" data-mobile-key-pass-cupboard>
                        @csrf
                        <input type="hidden" name="holder_id" value="{{ \App\Models\Key::CUPBOARD }}">
                        <button type="submit" data-mobile-sheet-open="return-to-cupboard"
                            class="flex w-full items-center justify-center gap-2 rounded-xl border border-zinc-950/10 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-950 hover:bg-zinc-50 disabled:opacity-60 dark:border-white/10 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                            <x-heroicon-o-archive-box class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                            {{ __('Return to cupboard') }}
                        </button>
                    </form>

                    <x-mobile.sheet name="return-to-cupboard" :heading="__('Return key to the cupboard?')"
                        :intro="__('You will no longer hold it. Only a team manager can give it out again.')">
                        <x-mobile.sheet-item type="submit" form="mobile-key-cupboard-confirm" data-needs-connection
                            icon="heroicon-o-archive-box">
                            {{ __('Yes, return to cupboard') }}
                        </x-mobile.sheet-item>

                        <x-slot:footer>
                            <form id="mobile-key-cupboard-confirm" method="post" action="{{ $key['pass']['url'] }}" hidden>
                                @csrf
                                <input type="hidden" name="holder_id" value="{{ \App\Models\Key::CUPBOARD }}">
                                <input type="hidden" name="confirmed" value="1">
                            </form>
                            <p data-sheet-offline-note hidden class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('Returning a key needs a connection.') }}
                            </p>
                        </x-slot:footer>
                    </x-mobile.sheet>
                @endif
            </section>
        @endif
    </div>
</x-mobile.layout>
