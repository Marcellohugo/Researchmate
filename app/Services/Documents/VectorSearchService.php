<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\PaperChunk;
use App\Models\ResearchProject;
use RuntimeException;

/** Menggabungkan peringkat kemiripan Qdrant dengan teks dan identitas sumber yang sah dari basis data. */
class VectorSearchService
{
    /** Menyediakan klien Qdrant sebagai pemeringkat kemiripan embedding. */
    public function __construct(private QdrantService $qdrant) {}

    /**
     * Memvalidasi kueri, membatasi kandidat pada indeks proyek yang cocok, lalu mengembalikan cuplikan sesuai peringkat.
     *
     * @param  list<float>  $embedding
     * @return list<array<string, mixed>>
     */
    public function search(ResearchProject $project, array $embedding, int $limit = 5, ?int $paperId = null): array
    {
        $this->qdrant->validateVector($embedding);
        if ($limit < 1 || $limit > 30) {
            throw new RuntimeException('Parameter pencarian vektor tidak valid.');
        }
        $model = (string) config('ai.embed_model');
        // PostgreSQL menentukan kandidat yang benar-benar milik proyek, terindeks, serta cocok model/dimensi sebelum Qdrant mencari.
        $query = PaperChunk::query()->with('document.paper')
            ->whereNotNull('embedding')
            ->whereHas('document', fn ($q) => $q->where('project_id', $project->id)->where('extraction_status', 'indexed')
                ->when($paperId !== null, fn ($q) => $q->where('paper_id', $paperId)))
            ->where('embedding_model', $model)->where('embedding_dimensions', count($embedding));
        $ids = array_values((clone $query)->get(['id'])->map(fn (PaperChunk $chunk): int => $chunk->id)->all());
        $matches = $this->qdrant->search($project->id, $model, $embedding, $ids, $limit);
        $chunks = $query->whereIn('id', array_column($matches, 'id'))->get()->keyBy('id');
        $overrides = $chunks->isEmpty() ? collect() : $project->projectPapers()
            ->whereIn('paper_id', $chunks->pluck('document.paper_id'))
            ->pluck('metadata_overrides', 'paper_id');
        // Hasil vektor dipadukan kembali dengan chunk database agar point asing atau usang tidak menjadi bukti.
        $results = [];
        foreach ($matches as $match) {
            $chunk = $chunks->get($match['id']);
            if ($chunk !== null) {
                $paper = $chunk->document->paper;
                if ($paper !== null) {
                    $paper = clone $paper;
                    $paper->forceFill($overrides->get($paper->id) ?? []);
                }
                $results[] = [
                    'chunk_id' => $chunk->id, 'document_id' => $chunk->document_id, 'paper_id' => $chunk->document->paper_id,
                    'title' => $paper === null ? $chunk->document->original_filename : $paper->title,
                    'authors' => $paper === null ? [] : $paper->authors,
                    'publication_year' => $paper?->publication_year,
                    'page_number' => $chunk->page_number, 'content' => $chunk->content, 'score' => $match['score'],
                ];
            }
        }

        return $results;
    }
}
