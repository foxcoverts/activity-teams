@props([
    'name',
    'label',
    'labelSrOnly' => false,
    'options' => [],
    'selected' => null,
    'form' => null,
    'placeholder' => null,
    'searchable' => false,
    'required' => true,
    'error' => null,
])

@php
    /** @var list<\App\Support\Mobile\SelectOption> $options */
    $id = 'mobile-select-'.\Illuminate\Support\Str::slug($name);
    $groups = collect($options)->groupBy(fn (\App\Support\Mobile\SelectOption $option): string => $option->group ?? '');
    $error ??= $errors->first($name) ?: null;
@endphp

{{-- The native select stays the submitted field; any enhancer must write its choice back here. --}}
<div {{ $attributes->class('space-y-1.5') }} data-mobile-select @if ($searchable) data-searchable @endif>
    <label for="{{ $id }}"
        @class([
            'sr-only' => $labelSrOnly,
            'block text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400' => ! $labelSrOnly,
        ])>
        {{ $label }}
    </label>
    <div class="relative">
        <select id="{{ $id }}" name="{{ $name }}" @if (filled($form)) form="{{ $form }}" @endif @required($required)
            @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            class="block w-full appearance-none rounded-lg border border-zinc-950/10 bg-white py-2.5 pr-10 pl-3 text-sm text-zinc-950 focus:border-sky-600 focus:ring-2 focus:ring-sky-600/20 focus:outline-none disabled:opacity-60 dark:border-white/10 dark:bg-zinc-900 dark:text-white">
            @if (filled($placeholder))
                <option value="" disabled @selected(blank($selected))>{{ $placeholder }}</option>
            @endif
            @foreach ($groups as $group => $groupOptions)
                @if ($group !== '')
                    <optgroup label="{{ $group }}">
                @endif
                @foreach ($groupOptions as $option)
                    <option value="{{ $option->value }}" @selected((string) $selected === $option->value) @disabled($option->disabled)>
                        {{ $option->nativeLabel() }}
                    </option>
                @endforeach
                @if ($group !== '')
                    </optgroup>
                @endif
            @endforeach
        </select>
        <x-heroicon-o-chevron-up-down
            class="pointer-events-none absolute top-1/2 right-3 size-5 -translate-y-1/2 text-zinc-400 dark:text-zinc-500" />
    </div>
    @if ($error)
        <p id="{{ $id }}-error" class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif
    <script type="application/json" data-mobile-select-options>@json(collect($options)->map->toArray()->values())</script>
    @foreach ($options as $option)
        @if (filled($option->icon))
            <template data-mobile-select-icon="{{ $option->value }}">
                <x-filament::icon :icon="$option->icon" class="size-4 shrink-0" />
            </template>
        @endif
    @endforeach
</div>
