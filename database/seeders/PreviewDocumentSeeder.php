<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Document;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class PreviewDocumentSeeder extends Seeder
{
    public function run(): void
    {
        $team = Team::query()->where('slug', 'climbing')->firstOrFail();
        $uploader = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();

        $title = 'Climbing Session Safety Checklist (Preview)';
        if (Document::query()->forTeam($team)->where('title', $title)->exists()) {
            return;
        }

        $filePath = 'documents/'.$team->getKey().'/preview-climbing-session-safety-checklist.pdf';
        if (! Storage::disk('local')->put($filePath, $this->previewDocumentPdf())) {
            throw new \RuntimeException('Could not write the preview document file.');
        }

        Document::query()->create([
            'team_id' => $team->getKey(),
            'uploader_id' => $uploader->getKey(),
            'title' => $title,
            'notes' => 'Preview copy only. Refer to the team’s approved activity procedures.',
            'file_path' => $filePath,
            'file_name' => 'Climbing session safety checklist.pdf',
        ]);
    }

    private function previewDocumentPdf(): string
    {
        $stream = "BT\n/F1 16 Tf\n72 720 Td\n(Preview copy - refer to your team's approved activity procedures.) Tj\nET";
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            5 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";
    }
}
