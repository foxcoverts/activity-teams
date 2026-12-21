<?php

namespace App\Filament\Admin\Resources\InboundMails\Pages;

use App\Filament\Admin\Resources\InboundMails\InboundMailResource;
use App\Filament\Support\RefreshesNavigationChrome;
use App\Filament\Support\SubmitsOnModEnter;
use App\Models\Comment;
use App\Models\InboundMail;
use App\Support\EmailReply\InboundReplyFixtureExporter;
use App\Support\ResolveInboundReviewInbox;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\ViewComponent;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @method InboundMail getRecord()
 */
class ViewInboundMail extends ViewRecord
{
    protected static string $resource = InboundMailResource::class;

    /**
     * @return ViewComponent[]
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('editComment')
                ->label(__('Edit comment'))
                ->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn (): bool => $this->linkedComment() instanceof Comment)
                ->fillForm(fn (): array => [
                    'body' => $this->linkedComment()?->body,
                ])
                ->schema([
                    Textarea::make('body')
                        ->label(__('Comment'))
                        ->required()
                        ->rows(8)
                        ->extraAlpineAttributes(SubmitsOnModEnter::attributes()),
                ])
                ->action(function (array $data): void {
                    $comment = $this->linkedComment();

                    if (! $comment instanceof Comment) {
                        return;
                    }

                    $comment->update([
                        'body' => trim((string) $data['body']),
                    ]);

                    Notification::make()
                        ->title(__('Comment updated'))
                        ->success()
                        ->send();
                }),
            Action::make('deleteComment')
                ->label(__('Delete comment'))
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->linkedComment() instanceof Comment)
                ->action(function (): void {
                    $comment = $this->linkedComment();

                    if (! $comment instanceof Comment) {
                        return;
                    }

                    $comment->delete();

                    Notification::make()
                        ->title(__('Comment deleted'))
                        ->success()
                        ->send();
                }),
            Action::make('exportParserFixture')
                ->label(__('Export parser fixture'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (InboundReplyFixtureExporter $exporter): StreamedResponse {
                    /** @var InboundMail $record */
                    $record = $this->getRecord();
                    $export = $exporter->exportToZip($record, $this->linkedComment());

                    return response()->streamDownload(
                        function () use ($export): void {
                            echo (string) file_get_contents($export['path']);
                            File::delete($export['path']);
                        },
                        $export['slug'].'.zip',
                        ['Content-Type' => 'application/zip'],
                    );
                }),
            Action::make('markReviewed')
                ->label(__('Mark reviewed'))
                ->icon(Heroicon::OutlinedCheck)
                ->visible(fn (): bool => $this->getRecord()->reviewed_at === null)
                ->action(function (ResolveInboundReviewInbox $resolveInbox): void {
                    /** @var InboundMail $record */
                    $record = $this->getRecord();
                    $record->markReviewed()->save();
                    $resolveInbox();

                    RefreshesNavigationChrome::dispatch($this);

                    Notification::make()
                        ->title(__('Marked reviewed'))
                        ->success()
                        ->send();
                }),
            DeleteAction::make()
                ->after(function (): void {
                    RefreshesNavigationChrome::dispatch($this);
                }),
        ];
    }

    private function linkedComment(): ?Comment
    {
        /** @var InboundMail $record */
        $record = $this->getRecord();

        return $record->linkedComment();
    }
}
