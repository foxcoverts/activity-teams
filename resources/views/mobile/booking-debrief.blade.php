@php
    use App\Support\BookingWhen;
    $selectedEquipmentSetIds = old('equipment_set_ids', []);
    $selectedEquipmentSetIds = is_array($selectedEquipmentSetIds) ? array_map('strval', $selectedEquipmentSetIds) : [];
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    <div class="space-y-6">
        <section class="space-y-1">
            <h1 class="text-base font-semibold text-zinc-950 dark:text-white">{{ __('Complete debrief') }}</h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ $booking->activityTitle() }} · {{ BookingWhen::format($booking) }}
            </p>
        </section>

        <form id="mobile-debrief-form" method="post" action="{{ route('mobile.booking.debrief.store', $booking) }}" class="space-y-6">
            @csrf

            <section class="space-y-4 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
                <h2 class="text-sm font-semibold text-zinc-950 dark:text-white">{{ __('Session') }}</h2>
                <div class="space-y-1.5">
                    <label for="debrief-hours" class="block text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Operating hours') }}
                    </label>
                    <input id="debrief-hours" name="hours" type="number" min="0" max="999" step="0.25"
                        inputmode="decimal" required value="{{ old('hours', $booking->suggestedOperatingHours()) }}"
                        @class([
                            'block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-zinc-950 focus:border-sky-600 focus:ring-2 focus:ring-sky-600/20 focus:outline-none dark:bg-zinc-900 dark:text-white',
                            'border-rose-500 dark:border-rose-500' => $errors->has('hours'),
                            'border-zinc-950/10 dark:border-white/10' => ! $errors->has('hours'),
                        ])>
                    @error('hours')
                        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-1.5">
                    <label for="debrief-participant-count" class="block text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Participant numbers') }}
                    </label>
                    <input id="debrief-participant-count" name="participant_count" type="number" min="0" max="9999"
                        step="1" inputmode="numeric" required value="{{ old('participant_count') }}"
                        @class([
                            'block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-zinc-950 focus:border-sky-600 focus:ring-2 focus:ring-sky-600/20 focus:outline-none dark:bg-zinc-900 dark:text-white',
                            'border-rose-500 dark:border-rose-500' => $errors->has('participant_count'),
                            'border-zinc-950/10 dark:border-white/10' => ! $errors->has('participant_count'),
                        ])>
                    @error('participant_count')
                        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <x-mobile.select
                    name="weather"
                    :label="__('Weather')"
                    :options="$weatherOptions"
                    :selected="old('weather')"
                    :placeholder="__('No weather')"
                    :required="false"
                    :error="$errors->first('weather') ?: null"
                />
                <div class="space-y-1.5">
                    <label for="debrief-notes" class="block text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Notes') }}
                    </label>
                    <textarea id="debrief-notes" name="notes" maxlength="255" rows="3"
                        class="block w-full rounded-lg border border-zinc-950/10 bg-white px-3 py-2.5 text-sm text-zinc-950 focus:border-sky-600 focus:ring-2 focus:ring-sky-600/20 focus:outline-none dark:border-white/10 dark:bg-zinc-900 dark:text-white">{{ old('notes') }}</textarea>
                    @error('notes')
                        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            @if ($equipmentGroups->isNotEmpty())
                <section class="space-y-4 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
                    <h2 class="text-sm font-semibold text-zinc-950 dark:text-white">{{ __('Equipment used') }}</h2>
                    @error('equipment_set_ids')
                        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>
                    @enderror
                    @foreach ($equipmentGroups as $group)
                        <fieldset class="space-y-2">
                            <legend class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                                {{ $group['label'] }}
                            </legend>
                            @foreach ($group['sets'] as $set)
                                <label class="flex items-center gap-3 rounded-lg border border-zinc-950/5 px-3 py-2.5 text-sm text-zinc-800 dark:border-white/10 dark:text-zinc-200">
                                    <input type="checkbox" name="equipment_set_ids[]" value="{{ $set->getKey() }}"
                                        @checked(in_array((string) $set->getKey(), $selectedEquipmentSetIds, true))
                                        class="size-4 rounded border-zinc-300 text-sky-600 focus:ring-sky-600 dark:border-zinc-600">
                                    <span>{{ $set->name }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    @error('equipment_set_ids.*')
                        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>
                    @enderror
                </section>
            @endif
        </form>

        @include('mobile.partials.rollcall', [
            'rollcallState' => $rollcallState,
            'addableOptions' => $addableOptions,
            'markOptions' => $markOptions,
            'formId' => 'mobile-debrief-form',
            'addAttendeeAction' => route('mobile.booking.debrief.add-attendee', $booking),
        ])

        @error('debrief')
            <p class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100" role="alert">
                {{ $message }}
            </p>
        @enderror

        <div class="grid gap-2">
            <button type="submit" form="mobile-debrief-form" name="intent" value="save"
                class="w-full rounded-xl bg-sky-600 px-3 py-3 text-sm font-semibold text-white hover:bg-sky-500">
                {{ __('Save debrief') }}
            </button>
            <a href="{{ route('mobile.booking', $booking) }}" data-mobile-nav="back"
                class="flex w-full items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                {{ __('Cancel') }}
            </a>
        </div>
    </div>
</x-mobile.layout>
