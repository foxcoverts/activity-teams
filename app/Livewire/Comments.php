<?php

namespace App\Livewire;

use App\Actions\PostCommentAction;
use App\Actions\RemoveCommentAction;
use App\Actions\UpdateCommentAction;
use App\Contracts\Commentable;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\Task;
use App\Models\User;
use App\Support\CommentThread;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Comments extends Component
{
    public Booking|Task|null $record = null;

    #[Locked]
    public ?string $highlightId = null;

    public string $body = '';

    public bool $showOlder = false;

    public ?string $editingId = null;

    public string $editBody = '';

    public function mount(Booking|Task|null $record = null, ?string $highlightId = null): void
    {
        abort_unless($record instanceof Booking || $record instanceof Task, 404);

        $this->record = $this->commentable($record->getKey());
        $this->highlightId = filled($highlightId) ? $highlightId : null;

        abort_unless($this->viewer()?->can('view', $this->record) ?? false, 403);
    }

    public function post(): void
    {
        $commentable = $this->currentCommentable();
        $viewer = $this->viewer();
        abort_unless($viewer instanceof User && $viewer->can('create', [Comment::class, $commentable]), 403);

        $this->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        (new PostCommentAction)($commentable, $viewer, $this->body);

        $this->body = '';
        $this->record = $this->commentable($commentable->getKey());

        Notification::make()->success()->title(__('Comment posted.'))->send();
    }

    public function startEdit(string $commentId): void
    {
        $comment = $this->comment($commentId);
        abort_unless($this->viewer()?->can('update', $comment) ?? false, 403);

        $this->editingId = $comment->getKey();
        $this->editBody = $comment->body;
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editBody = '';
    }

    public function saveEdit(): void
    {
        abort_unless(filled($this->editingId), 404);

        $comment = $this->comment($this->editingId);
        $viewer = $this->viewer();
        abort_unless($viewer instanceof User, 403);

        $this->validate([
            'editBody' => ['required', 'string', 'max:5000'],
        ]);

        (new UpdateCommentAction)($comment, $viewer, $this->editBody);
        $this->cancelEdit();

        Notification::make()->success()->title(__('Comment updated.'))->send();
    }

    public function remove(string $commentId): void
    {
        $comment = $this->comment($commentId);
        $viewer = $this->viewer();
        abort_unless($viewer instanceof User, 403);

        (new RemoveCommentAction)($comment, $viewer);

        if ($this->editingId === $commentId) {
            $this->cancelEdit();
        }

        Notification::make()->success()->title(__('Removed'))->send();
    }

    public function restore(string $commentId): void
    {
        $comment = $this->comment($commentId);
        abort_unless($this->viewer()?->can('restore', $comment) ?? false, 403);

        $comment->restore();

        Notification::make()->success()->title(__('Restored'))->send();
    }

    public function showOlderComments(): void
    {
        $this->showOlder = true;
    }

    #[On('task-status-changed')]
    public function refreshAfterTaskStatusChange(string $taskId): void
    {
        if (! $this->record instanceof Task || (string) $this->record->getKey() !== $taskId) {
            return;
        }

        $this->record = $this->commentable($taskId);
    }

    /**
     * Whether the comments block should occupy layout on a commentable view.
     *
     * @param  Commentable<*>&Model  $commentable
     */
    public static function shouldShowPanel(Commentable&Model $commentable, User $viewer): bool
    {
        return CommentThread::shouldShowPanel($commentable, $viewer);
    }

    public function render(): View
    {
        $commentable = $this->currentCommentable();
        $viewer = $this->viewer();
        abort_unless($viewer?->can('view', $commentable) ?? false, 403);

        $thread = CommentThread::thread($commentable, $viewer, $this->highlightId, $this->showOlder);

        if (! $thread['target'] instanceof Comment) {
            $this->highlightId = null;
        }

        return view('filament.comments.panel', [
            'rows' => $thread['visible']->map(fn (Comment $comment): array => $this->row($comment, $commentable, $viewer, $thread['target']))->values(),
            'canPost' => $thread['can_post'],
            'hasOlder' => $thread['has_older'],
            'showOlder' => $this->showOlder,
            'highlightId' => $thread['target']?->getKey(),
            'showPanel' => $thread['show_panel'],
            'viewer' => $viewer,
        ]);
    }

    /**
     * @param  Commentable<*>&Model  $commentable
     * @return Collection<int, Comment>
     */
    public static function visibleCommentsFor(Commentable&Model $commentable, User $viewer): Collection
    {
        return CommentThread::visibleFor($commentable, $viewer);
    }

    /**
     * @param  Commentable<*>&Model  $commentable
     * @return array<string, mixed>
     */
    private function row(Comment $comment, Commentable&Model $commentable, User $viewer, ?Comment $target): array
    {
        $author = $comment->author;

        return [
            ...CommentThread::row($comment, $commentable, $viewer, $target),
            'authorUser' => $author ?? new User,
            'editing' => $this->editingId === $comment->getKey(),
        ];
    }

    private function currentCommentable(): Booking|Task
    {
        abort_unless($this->record instanceof Booking || $this->record instanceof Task, 404);

        return $this->commentable($this->record->getKey());
    }

    private function comment(string $id): Comment
    {
        $commentable = $this->currentCommentable();
        $comment = CommentThread::find($commentable, $id);
        abort_unless($comment instanceof Comment, 404);

        return $comment;
    }

    private function viewer(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private function commentable(string $id): Booking|Task
    {
        abort_unless($this->record instanceof Booking || $this->record instanceof Task, 404);

        return $this->record::query()->findOrFail($id);
    }
}
