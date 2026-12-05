<?php

namespace App\Support\EmailReply;

use App\Models\Comment;
use App\Models\InboundMail;
use Illuminate\Support\Str;
use ZipArchive;

final class InboundReplyFixtureExporter
{
    public function __construct(
        private readonly InboundReplyAnonymizer $anonymizer = new InboundReplyAnonymizer,
        private readonly InboundReplySource $source = new InboundReplySource,
    ) {}

    /**
     * @return array{slug: string, path: string}
     */
    public function exportToZip(InboundMail $mail, ?Comment $comment = null): array
    {
        $comment ??= $mail->linkedComment();
        $parsed = $this->source->parse($mail);
        $extracted = $this->source->extract($mail);
        $slug = $this->slug($mail);
        $tempDir = storage_path('app/tmp/inbound-reply-fixtures/'.$slug.'-'.Str::random(6));
        $caseDir = $tempDir.'/'.$slug;

        if (! is_dir($caseDir) && ! mkdir($caseDir, 0755, true) && ! is_dir($caseDir)) {
            throw new \RuntimeException('Unable to create fixture export directory.');
        }

        $payload = json_decode($mail->getAttributes()['body'] ?? '{}', true);
        $scrubbedPayload = is_array($payload) ? $this->anonymizer->scrubPayload($payload) : [];

        $kind = $extracted['kind'] ?? 'plain';
        $raw = $this->anonymizer->scrubText((string) ($extracted['preferred'] ?? $mail->messageText() ?? ''));

        if ($kind === 'imip') {
            file_put_contents($caseDir.'/input.ics', $raw);
            $emailBody = $mail->messageText();

            if (filled($emailBody)) {
                file_put_contents($caseDir.'/email-body.txt', $this->anonymizer->scrubText($emailBody));
            }
        } else {
            file_put_contents($caseDir.'/input.txt', $raw !== '' ? $raw : $this->anonymizer->scrubText((string) $mail->messageText()));
        }

        $expected = $comment?->body ?? $parsed->body;
        file_put_contents($caseDir.'/expected.txt', $this->anonymizer->scrubText((string) $expected));

        if ($scrubbedPayload !== []) {
            file_put_contents(
                $caseDir.'/payload.json',
                json_encode($scrubbedPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n",
            );
        }

        $meta = [
            'id' => $slug,
            'description' => 'Exported from inbound mail '.$mail->getKey(),
            'source' => $kind === 'imip' ? 'imip' : 'plain',
            'expected_flags' => $parsed->flags,
            'notes' => $comment instanceof Comment && $comment->wasManuallyEdited()
                ? 'expected.txt seeded from Admin-edited comment body'
                : 'expected.txt seeded from linked comment or live parser output',
        ];

        file_put_contents(
            $caseDir.'/meta.json',
            json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n",
        );

        $zipPath = $tempDir.'/'.$slug.'.zip';
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create fixture zip.');
        }

        foreach (scandir($caseDir) ?: [] as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $zip->addFile($caseDir.'/'.$file, $slug.'/'.$file);
        }

        $zip->close();

        return [
            'slug' => $slug,
            'path' => $zipPath,
        ];
    }

    private function slug(InboundMail $mail): string
    {
        $base = Str::slug(Str::limit((string) ($mail->subject ?? 'inbound-reply'), 40, ''));

        return ($base !== '' ? $base : 'inbound-reply').'-'.Str::lower(Str::substr((string) $mail->getKey(), -6));
    }
}
