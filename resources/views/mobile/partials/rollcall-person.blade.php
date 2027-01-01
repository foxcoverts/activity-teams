<div class="flex items-center gap-3 rounded-lg border border-zinc-950/5 p-3 dark:border-white/10">
    <img src="{{ $person['avatar_url'] }}" alt=""
        class="size-9 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800" width="36" height="36">
    <div class="min-w-0 flex-1">
        <p class="truncate text-sm font-medium text-zinc-950 dark:text-white">{{ $person['name'] }}</p>
        <x-mobile.select
            :name="'marks['.$person['user_id'].']'"
            :label="$person['name']"
            label-sr-only
            :options="$markOptions"
            :selected="$person['mark']"
            :form="$formId ?? null"
            :required="false"
        />
    </div>
</div>
