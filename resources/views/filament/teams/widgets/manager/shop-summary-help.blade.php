<ul class="space-y-4">
    @foreach ($summaries as $summary)
        <li>
            <p class="font-medium text-gray-950 dark:text-white">{{ $summary['label'] }}</p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $summary['description'] }}</p>
        </li>
    @endforeach
</ul>
