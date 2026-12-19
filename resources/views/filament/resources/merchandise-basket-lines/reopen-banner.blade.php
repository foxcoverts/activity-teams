<div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 mb-6">
    <div class="px-6 py-4 flex flex-wrap items-start justify-between gap-3">
        <div class="space-y-1">
            <p class="text-sm font-semibold text-gray-950 dark:text-white">
                {{ __('Amending order') }}
            </p>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ __('You are changing an existing order in your basket. Submit to apply changes, or cancel to leave the order as it was.') }}
            </p>
            <a href="{{ $orderUrl }}" class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">
                {{ __('View order') }}
            </a>
        </div>

        <div>
            {{ $this->cancelReopenAction }}
        </div>
    </div>
</div>
