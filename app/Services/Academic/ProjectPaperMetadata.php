<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\Paper;
use App\Models\ProjectPaper;
use App\Models\ResearchProject;
use Illuminate\Support\Collection;

/** Menerapkan koreksi metadata khusus proyek pada salinan artikel tanpa menimpa metadata global. */
class ProjectPaperMetadata
{
    /**
     * Menyalin atribut dan relasi artikel lalu melapisinya dengan metadata_overrides milik proyek.
     *
     * Hasil hanya salinan untuk tampilan/prompt; perubahan disimpan pada project_papers.
     */
    public function apply(Paper $paper, ResearchProject $project): Paper
    {
        $metadata = $project->projectPapers()->where('paper_id', $paper->id)->first()->metadata_overrides ?? [];

        return $this->effective($paper, $metadata);
    }

    /** @return Collection<int, Paper> Artikel dengan koreksi pemilik, diindeks berdasarkan ID artikel. */
    public function forProject(ResearchProject $project): Collection
    {
        return $project->projectPapers()->with('paper')->get()->toBase()
            ->mapWithKeys(fn (ProjectPaper $entry): array => [
                $entry->paper_id => $this->effective($entry->paper, $entry->metadata_overrides ?? []),
            ]);
    }

    /** @param array<string, mixed> $metadata */
    private function effective(Paper $paper, array $metadata): Paper
    {
        // Gunakan instance salinan untuk tampilan/prompt agar forceFill tidak mengubah artikel kanonis yang dipakai proyek lain.
        $effective = new Paper;
        $effective->setRawAttributes($paper->getAttributes(), true);
        $effective->setRelations($paper->getRelations());
        $effective->forceFill($metadata);

        return $effective;
    }
}
