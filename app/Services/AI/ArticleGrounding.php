<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\PaperAnalysis;
use App\Models\PaperChunk;
use App\Models\ResearchProject;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Recover explicit statements that can be lost between batches. Only the displayed
 * copy and new reviews use these excerpts. The original model output stays intact.
 */
final class ArticleGrounding
{
    /**
     * @param  Collection<int, PaperAnalysis>  $analyses
     * @return Collection<int, PaperAnalysis>
     */
    public static function forProject(ResearchProject $project, Collection $analyses): Collection
    {
        $ids = $analyses->where('evidence_level', 'full_text')->pluck('paper_id');
        if ($ids->isEmpty()) {
            return $analyses;
        }
        $chunks = PaperChunk::query()->join('documents', 'documents.id', '=', 'paper_chunks.document_id')
            ->where('documents.project_id', $project->id)->whereIn('documents.paper_id', $ids)
            ->where('documents.extraction_status', 'indexed')
            ->where(fn ($q) => $q->where('chunk_index', '<', 3)->orWhereLike('content', '%final sample%')->orWhereLike('content', '%sampel akhir%'))
            ->orderBy('document_id')->orderBy('chunk_index')
            ->get(['paper_chunks.id', 'document_id', 'documents.paper_id', 'page_number', 'chunk_index', 'content'])
            ->groupBy('paper_id');

        return $analyses->map(function (PaperAnalysis $analysis) use ($chunks): PaperAnalysis {
            $pages = $chunks->get($analysis->paper_id);
            if ($analysis->evidence_level !== 'full_text' || ! $pages || $pages->pluck('document_id')->unique()->count() !== 1) {
                return $analysis;
            }
            $copy = clone $analysis;
            $copy->structured_analysis = self::withExcerpts($analysis, $pages);

            return $copy;
        });
    }

    /**
     * @param  Collection<int, PaperChunk>  $pages
     * @return array<string, mixed>
     */
    private static function withExcerpts(PaperAnalysis $analysis, Collection $pages): array
    {
        $data = $analysis->structured_analysis;
        $excerpts = [];
        foreach ($pages as $chunk) {
            $text = Str::squish($chunk->content);
            $add = function (string $key, string $quote) use (&$excerpts, $chunk, $analysis): void {
                $excerpts[$key] ??= ['paper_id' => $analysis->paper_id, 'document_id' => $chunk->document_id,
                    'chunk_id' => $chunk->id, 'page_number' => $chunk->page_number, 'quote' => $quote];
            };
            if ($chunk->chunk_index === 0 && preg_match('/^(?:article\s+)?type\s*:?\s*(opinion|editorial)(?=\b|published)/iu', $text, $label)) {
                $add('type', $label[0]);
                $data['research_design'] = strcasecmp($label[1], 'opinion') === 0 ? 'Artikel opini' : 'Editorial';
                $data['methodology'] = 'Pandangan penulis. Periksa sumber primer untuk menilai dampak empiris.';
                $data['sample'] = $data['variables'] = null;
            }
            if (preg_match('/(?:^|(?<=[.!?])\s+)\K(?:the final sample (?:consisted of|included|comprised)|sampel akhir (?:terdiri dari|meliputi|sebanyak)) [^.!?]{0,220}\d[^.!?]{0,160}\./iu', $text, $sample)
                && ! preg_match('/\b(?:pilot|previous|earlier|et al|terdahulu|pendahuluan)\b/iu', $sample[0])) {
                $add('final_sample', $sample[0]);
            }
            if ($chunk->chunk_index >= 3 || ($chunk->page_number ?? 1) > 2) {
                continue;
            }
            // Only complete, contiguous sentences from the opening pages can be used.
            foreach (preg_split('/(?<=[.!?])\s+/u', $text) ?: [] as $sentence) {
                if (mb_strlen($sentence) > 400 || ! preg_match('/[.!?]$/u', $sentence)
                    || preg_match('/\b(?:pilot|previous|prior studies|earlier|et al|terdahulu|pendahuluan)\b/iu', $sentence)) {
                    continue;
                }
                if (preg_match('/^(?:researchers|we |data were|the sample|this study|peneliti|sampel |data dikumpulkan).*\b\d+\s+(?:\p{L}+\s+){0,3}(?:participants|students|teachers|respondents|mahasiswa|responden|peserta)\b/iu', $sentence)) {
                    $add('sample', $sentence);
                }
                if (preg_match('/^(?:(?:the |our )?(?:results|findings) (?:show|indicat|suggest|reveal)|hasil (?:studi|penelitian|analisis) (?:ini )?menunjukkan)/iu', $sentence)) {
                    $add('finding', $sentence);
                }
                if (preg_match('/^(?:by reviewing|(?:a |an |this study |we ).{0,80}(?:qualitative|quantitative|mixed.methods)|partial least squares|penelitian ini menggunakan)/iu', $sentence)) {
                    $add('method', $sentence);
                }
            }
        }
        if (! $excerpts) {
            return $data;
        }
        $sample = $excerpts['final_sample'] ?? $excerpts['sample'] ?? null;
        if ($sample && ! isset($excerpts['type'])) {
            $data['sample_note'] = 'Kutipan PDF'.($sample['page_number'] ? ' halaman '.$sample['page_number'] : '').'. Periksa jumlah dan kelompok peserta pada sumber asli.';
            $data['sample'] = '“'.$sample['quote'].'”';
            if (isset($excerpts['method'])) {
                $data['methodology'] = '“'.$excerpts['method']['quote'].'”';
                $method = $sample['quote'].' '.$excerpts['method']['quote'];
                $data['research_design'] = match (true) {
                    (bool) preg_match('/\bphenomenological qualitative design\b/i', $method) => 'Kualitatif fenomenologis',
                    (bool) preg_match('/\bquantitative approach\b/i', $method) => 'Pendekatan kuantitatif',
                    (bool) preg_match('/\breviewing .+literature and analy[sz]ing survey data\b/i', $method) => 'Tinjauan literatur dan analisis data survei',
                    default => $data['research_design'] ?? null,
                };
            }
        }
        $references = $data['evidence_references'] ?? [];
        foreach ($references as $ref) {
            if (isset($ref['quote'])) {
                $excerpts = array_filter($excerpts, fn (array $item): bool => $item['quote'] !== Str::squish($ref['quote']));
            }
        }
        $data['evidence_references'] = array_values(array_merge($excerpts, $references));

        return $data;
    }
}
