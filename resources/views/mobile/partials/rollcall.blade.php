<section id="confirm-attendance" tabindex="-1" aria-labelledby="confirm-attendance-heading"
    class="space-y-4 scroll-mt-20 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
    <div class="space-y-1">
        <h2 id="confirm-attendance-heading" class="text-sm font-semibold text-zinc-950 dark:text-white">
            {{ __('Confirm attendance') }}
        </h2>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            {{ __('Mark each person who attended or did not attend. Leave everyone else unmarked.') }}
        </p>
    </div>

    @error('marks')
        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>
    @enderror

    <div class="space-y-4">
        <div class="space-y-3">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                {{ __('To confirm') }}
            </h3>
            @forelse ($rollcallState['needs_confirming'] as $person)
                @include('mobile.partials.rollcall-person', [
                    'person' => $person,
                    'markOptions' => $markOptions,
                    'formId' => $formId ?? null,
                ])
            @empty
                <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('No attendees need confirming.') }}</p>
            @endforelse
        </div>

        @if ($rollcallState['confirmed'] !== [])
            <div class="space-y-3">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                    {{ __('Confirmed') }}
                </h3>
                @foreach ($rollcallState['confirmed'] as $person)
                    @include('mobile.partials.rollcall-person', [
                        'person' => $person,
                        'markOptions' => $markOptions,
                        'formId' => $formId ?? null,
                    ])
                @endforeach
            </div>
        @endif
    </div>

    @if ($addableOptions !== [])
        <div class="space-y-2 border-t border-zinc-200 pt-4 dark:border-white/10">
            @if (filled($addAttendeeAction ?? null))
                <form method="post" action="{{ $addAttendeeAction }}" class="space-y-2"
                    data-mobile-add-attendee-form="{{ $formId }}">
                    @csrf
                    <x-mobile.select
                        name="add_user_id"
                        :label="__('Add attendee')"
                        :options="$addableOptions"
                        :selected="old('add_user_id')"
                        :placeholder="__('Choose a person')"
                        searchable
                        :required="true"
                        :error="$errors->first('add_user_id') ?: null"
                    />
                    <button type="submit"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                        <x-heroicon-o-plus class="size-4" />
                        {{ __('Add attendee') }}
                    </button>
                </form>
            @else
                <x-mobile.select
                    name="add_user_id"
                    :label="__('Add attendee')"
                    :options="$addableOptions"
                    :selected="old('add_user_id')"
                    :placeholder="__('Choose a person')"
                    searchable
                    :required="false"
                    :error="$errors->first('add_user_id') ?: null"
                />
                <button type="submit" name="intent" value="add_attendee" formnovalidate
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                    <x-heroicon-o-plus class="size-4" />
                    {{ __('Add attendee') }}
                </button>
            @endif
        </div>
    @else
        <p class="border-t border-zinc-200 pt-4 text-sm text-zinc-600 dark:border-white/10 dark:text-zinc-400">
            {{ __('There are no other eligible attendees to add.') }}
        </p>
    @endif
</section>
