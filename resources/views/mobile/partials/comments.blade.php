@php
    use App\Support\CommentThread;

    $highlightId = is_string(request()->query('comment')) ? request()->query('comment') : null;
    $showOlder = request()->boolean('older');
    $editingId = is_string(request()->query('edit')) ? request()->query('edit') : null;
    $removingId = is_string(request()->query('remove')) ? request()->query('remove') : null;
    $window = CommentThread::windowRows($comments['items'], $highlightId, $showOlder);
    $open = $window['highlight_id'] !== null
        || filled($editingId)
        || filled($removingId)
        || $errors->has('body')
        || session('mobile_comments_open');
    $pageUrl = $comments['page_url'];
    $showOlderUrl = $window['highlight_id'] !== null
        ? $pageUrl.'?'.http_build_query(['comment' => $window['highlight_id'], 'older' => 1])
        : $pageUrl;
    $markdown = 'text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_p]:my-0 [&_a]:font-medium [&_a]:text-sky-700 dark:[&_a]:text-sky-400';
    $canRemoveAny = collect($comments['items'])->contains(fn (array $comment): bool => $comment['can_remove']);
@endphp

<details id="comments" data-mobile-comments{{ $open ? ' open' : '' }}
    class="group/comments overflow-hidden rounded-xl border border-zinc-950/5 bg-white open:shadow-sm dark:border-white/10 dark:bg-zinc-900">
    <summary
        class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
        <x-heroicon-o-chevron-right
            class="size-4 shrink-0 text-zinc-400 transition-transform group-open/comments:rotate-90 dark:text-zinc-500" />
        <span class="min-w-0 flex-1 group-open/comments:hidden">{{ $comments['summary'] }}</span>
        <span class="hidden min-w-0 flex-1 group-open/comments:block">{{ $comments['summary_short'] }}</span>
    </summary>

    <div class="space-y-4 border-t border-zinc-200 px-3 py-3 dark:border-white/10">
        @if ($window['has_older'] && ! $showOlder)
            <a href="{{ $showOlderUrl }}"
                class="inline-flex text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                {{ __('Show older comments') }}
            </a>
        @endif

        <ul class="space-y-4">
            @foreach ($window['visible'] as $comment)
                @php
                    $highlight = $window['highlight_id'] === $comment['id'];
                    $editing = $editingId === $comment['id'] && $comment['can_edit'];
                    $removing = $removingId === $comment['id'] && $comment['can_remove'];
                    $focus = $highlight || $editing || $removing;
                @endphp
                <li id="comment-{{ $comment['id'] }}"
                    data-mobile-comment
                    data-comment-body="{{ $comment['body'] }}"
                    data-comment-trashed="{{ $comment['trashed'] ? '1' : '0' }}"
                    @if ($highlight) data-mobile-comment-highlight @endif
                    @if ($focus) data-mobile-comment-focus @endif
                    @class([
                        'flex items-start gap-3',
                        'opacity-60' => $comment['trashed'],
                        'rounded-lg bg-sky-50 p-2 -mx-2 dark:bg-sky-950/40' => $highlight,
                    ])>
                    @if (filled($comment['avatar_url']))
                        <img src="{{ $comment['avatar_url'] }}" alt=""
                            class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800"
                            width="32" height="32">
                    @endif
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-medium text-zinc-950 dark:text-white">{{ $comment['author'] }}</p>
                            @if ($comment['is_manager'])
                                <x-mobile.chip :color="\App\Support\Palette::manager()">{{ __('Manager') }}</x-mobile.chip>
                            @endif
                            @if ($comment['is_lead'])
                                <x-mobile.chip :color="\App\Support\Palette::informative()">{{ __('Lead') }}</x-mobile.chip>
                            @endif
                            @if ($comment['is_assignee'])
                                <x-mobile.chip :color="\App\Support\Palette::informative()">{{ __('Assignee') }}</x-mobile.chip>
                            @endif
                            @if (filled($comment['when']))
                                <time class="text-xs text-zinc-500 dark:text-zinc-400" datetime="{{ $comment['when_iso'] }}"
                                    title="{{ $comment['when_full'] }}">{{ $comment['when'] }}</time>
                            @endif
                            @if (filled($comment['state']))
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $comment['state'] }}</span>
                            @endif
                        </div>

                        <div class="{{ $markdown }}" data-mobile-comment-body @if ($editing) hidden @endif>{!! $comment['body_html'] !!}</div>

                        @if ($comment['can_edit'])
                            <form method="post" action="{{ $comment['edit_url'] }}" class="space-y-2" data-mobile-comment-edit-form
                                @unless ($editing) hidden @endunless>
                                @csrf
                                <label class="sr-only" for="comment-edit-{{ $comment['id'] }}">{{ __('Edit comment') }}</label>
                                <textarea id="comment-edit-{{ $comment['id'] }}" name="body" rows="3" required maxlength="5000"
                                    class="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-950 dark:border-zinc-600 dark:bg-zinc-950 dark:text-white">{{ $editing ? old('body', $comment['body']) : $comment['body'] }}</textarea>
                                @if ($editing)
                                    @error('body')
                                        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert" data-mobile-flash-error>{{ $message }}</p>
                                    @enderror
                                @endif
                                <div class="flex gap-2">
                                    <button type="submit"
                                        class="inline-flex items-center justify-center rounded-xl bg-sky-600 px-3 py-2 text-sm font-semibold text-white hover:bg-sky-500">
                                        {{ __('Save') }}
                                    </button>
                                    <button type="button" data-mobile-comment-cancel
                                        class="inline-flex items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                                        {{ __('Cancel') }}
                                    </button>
                                    <noscript>
                                        <a href="{{ $pageUrl }}#comments"
                                            class="inline-flex items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                                            {{ __('Cancel') }}
                                        </a>
                                    </noscript>
                                </div>
                            </form>
                        @endif

                        @if ($removing)
                            <div class="space-y-2 rounded-xl border border-rose-200 bg-rose-50 p-3 dark:border-rose-900/60 dark:bg-rose-950/40">
                                <p class="text-sm text-rose-900 dark:text-rose-100">{{ __('Remove this comment?') }}</p>
                                <p class="text-sm text-rose-900/80 dark:text-rose-100/80">{{ $comment['body'] }}</p>
                                <div class="flex gap-2">
                                    <form method="post" action="{{ $comment['remove_url'] }}">
                                        @csrf
                                        <button type="submit"
                                            class="inline-flex items-center justify-center rounded-xl bg-rose-600 px-3 py-2 text-sm font-semibold text-white hover:bg-rose-500">
                                            {{ __('Remove') }}
                                        </button>
                                    </form>
                                    <a href="{{ $pageUrl }}#comments"
                                        class="inline-flex items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                                        {{ __('Cancel') }}
                                    </a>
                                </div>
                            </div>
                        @elseif (! $editing && ($comment['can_edit'] || $comment['can_remove']))
                            <p class="flex flex-wrap gap-3 text-sm" data-mobile-comment-actions>
                                @if ($comment['can_edit'])
                                    <button type="button" data-mobile-comment-edit data-mobile-comment-write
                                        class="font-medium text-sky-700 hover:text-sky-600 disabled:opacity-60 dark:text-sky-400 dark:hover:text-sky-300">
                                        {{ __('Edit') }}
                                    </button>
                                    <noscript>
                                        <a href="{{ $pageUrl }}?edit={{ $comment['id'] }}"
                                            class="font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                                            {{ __('Edit') }}
                                        </a>
                                    </noscript>
                                @endif
                                @if ($comment['can_remove'])
                                    <button type="button" data-mobile-comment-remove data-mobile-comment-write
                                        data-remove-url="{{ $comment['remove_url'] }}"
                                        class="font-medium text-rose-700 hover:text-rose-600 disabled:opacity-60 dark:text-rose-400 dark:hover:text-rose-300">
                                        {{ __('Remove') }}
                                    </button>
                                    <noscript>
                                        <a href="{{ $pageUrl }}?remove={{ $comment['id'] }}"
                                            class="font-medium text-rose-700 hover:text-rose-600 dark:text-rose-400 dark:hover:text-rose-300">
                                            {{ __('Remove') }}
                                        </a>
                                    </noscript>
                                @endif
                            </p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        @if ($comments['can_post'])
            <form method="post" action="{{ $comments['post_url'] }}" class="space-y-2" data-mobile-comment-composer>
                @csrf
                <label class="sr-only" for="comment-body">{{ __('Add a comment') }}</label>
                <textarea id="comment-body" name="body" rows="3" required maxlength="5000"
                    placeholder="{{ __('Add a comment…') }}"
                    class="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-950 placeholder:text-zinc-400 dark:border-zinc-600 dark:bg-zinc-950 dark:text-white dark:placeholder:text-zinc-500">{{ $editingId || $removingId ? '' : old('body') }}</textarea>
                @error('body')
                    @unless ($editingId)
                        <p class="text-sm text-rose-700 dark:text-rose-300" role="alert" data-mobile-flash-error>{{ $message }}</p>
                    @endunless
                @enderror
                <button type="submit"
                    class="inline-flex w-full items-center justify-center rounded-xl bg-sky-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-sky-500">
                    {{ __('Post') }}
                </button>
                <p class="text-xs text-zinc-500 dark:text-zinc-400" data-mobile-comment-offline hidden>
                    {{ __('Posting a comment needs a connection.') }}
                </p>
            </form>
        @endif
    </div>
</details>

@if ($canRemoveAny)
    <x-mobile.sheet name="comment-remove" :heading="__('Remove this comment?')"
        data-heading="{{ __('Remove this comment?') }}"
        data-heading-complete="{{ __('Remove this comment completely?') }}">
        <x-slot:footer>
            <div class="mt-3" data-comment-remove-preview></div>
            <button type="submit" form="mobile-comment-remove-form" data-needs-connection
                class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-rose-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-rose-500 aria-disabled:pointer-events-none aria-disabled:opacity-50">
                <x-heroicon-o-trash class="size-4 shrink-0" />
                {{ __('Remove') }}
            </button>
            <form id="mobile-comment-remove-form" method="post" hidden>
                @csrf
            </form>
            <p data-sheet-offline-note hidden class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Removing a comment needs a connection.') }}
            </p>
        </x-slot:footer>
    </x-mobile.sheet>
@endif
