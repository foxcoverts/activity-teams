@php
    use App\Support\EmailReply\InboundReplySource;

    /** @var \App\Models\InboundMail $record */
    $record = $getRecord();
    $source = new InboundReplySource;
    $comment = $record->linkedComment();
    $parsed = $source->parse($record);
    $raw = $source->rawPreview($record) ?? $record->messageText();
    $parsedBody = $parsed->body;

    $default = match (true) {
        $comment !== null => 'comment',
        filled($parsedBody) => 'parsed',
        default => 'raw',
    };

    $tabs = [];

    if ($comment !== null) {
        $tabs['comment'] = __('Comment');
    }

    $tabs['parsed'] = __('Parsed');
    $tabs['raw'] = __('Raw');
@endphp

<div
    x-data="{ tab: @js($default) }"
    class="space-y-3"
>
    <div class="flex flex-wrap gap-2">
        @foreach ($tabs as $key => $label)
            <button
                type="button"
                class="rounded-md px-3 py-1.5 text-sm font-medium transition"
                x-on:click="tab = @js($key)"
                x-bind:class="tab === @js($key)
                    ? 'bg-primary-600 text-white'
                    : 'bg-gray-100 text-gray-700 dark:bg-white/5 dark:text-gray-200'"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($comment !== null)
        <div x-show="tab === 'comment'" x-cloak class="prose dark:prose-invert max-w-none whitespace-pre-wrap text-sm">{{ $comment->body }}</div>
    @endif

    <div x-show="tab === 'parsed'" x-cloak class="prose dark:prose-invert max-w-none whitespace-pre-wrap text-sm">
        @if (filled($parsedBody))
            {{ $parsedBody }}
        @else
            <span class="text-gray-500 italic">{{ __('Nothing left after parsing.') }}</span>
        @endif
    </div>

    <div x-show="tab === 'raw'" x-cloak class="prose dark:prose-invert max-w-none whitespace-pre-wrap text-sm font-mono">
        @if (filled($raw))
            {{ $raw }}
        @else
            <span class="text-gray-500 italic">{{ __('No body text.') }}</span>
        @endif
    </div>
</div>
