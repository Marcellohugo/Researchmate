<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Paper;
use App\Models\PaperChunk;
use App\Models\ResearchProject;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\AI\OllamaService;
use Illuminate\Support\Collection;

/** Mengubah pertanyaan beserta konteks riset menjadi embedding untuk menemukan cuplikan PDF yang relevan. */
class RetrievalService
{
    /** Menyediakan gateway embedding dan pencarian vektor proyek. */
    public function __construct(private OllamaService $ai, private VectorSearchService $search) {}

    /**
     * Menghentikan pencarian jika belum ada dokumen terindeks, lalu membatasi panjang konteks sebelum membuat embedding.
     *
     * @return list<array<string, mixed>>
     */
    public function retrieve(ResearchProject $project, string $question): array
    {
        if (! $project->documents()->where('extraction_status', 'indexed')->exists()) {
            return [];
        }

        $titles = [];
        $papers = app(ProjectPaperMetadata::class)->forProject($project);
        foreach ($papers as $paper) {
            $title = $paper->getAttribute('title');
            if (! is_string($title)) {
                continue;
            }
            foreach (array_unique([$title, explode(':', $title, 2)[0]]) as $candidate) {
                $candidate = $this->normalizeTitle($candidate);
                if (mb_strlen($candidate) >= 24 && count(explode(' ', $candidate)) >= 4) {
                    $titles[$candidate][] = $paper->id;
                }
            }
        }
        // Cocokkan judul panjang lebih dahulu agar subjudul membedakan artikel dengan judul utama yang sama.
        uksort($titles, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $remaining = ' '.$this->normalizeTitle($question).' ';
        $matches = [];
        foreach ($titles as $title => $ids) {
            $remaining = str_replace(' '.$title.' ', ' ', $remaining, $count);
            if ($count > 0) {
                $matches = array_merge($matches, $ids);
            }
        }
        $matches = array_values(array_unique($matches));
        $focus = trim($remaining);
        $limit = (int) config('ai.retrieval_limit', 5);
        $includeReferences = (bool) preg_match('/\b(?:daftar pustaka|referensi(?:nya)?|rujukan(?:nya)?|bibliografi|bibliography|references?|cited|doi|dikutip|disitasi|dirujuk)\b/u', $focus);
        if (config('ai.text_index_only', false)) {
            return $this->retrieveText($project, $papers, $focus, $matches, min(30, max(1, $limit)), $includeReferences);
        }

        // Gabungkan topik, pertanyaan penelitian, kata kunci, dan pertanyaan terbaru agar retrieval mengikuti arah proyek saat ini.
        $input = 'Topik riset: '.mb_substr($project->topic, 0, 255)
            ."\nPertanyaan riset: ".mb_substr($project->research_question, 0, 1000)
            ."\nKata kunci: ".mb_substr($project->keywords ?? '', 0, 500)
            ."\nPertanyaan pengguna: ".mb_substr($question, 0, 4000);

        // A long title already constrains the PDF. Embed the actual question so
        // a section on methods can outrank the title page or bibliography.
        if ($matches && mb_strlen($focus) >= 15) {
            $input = $focus;
        }
        $embedding = $this->ai->generateEmbedding(mb_substr($input, 0, 6000));
        $pool = min(30, $limit * 3);
        if ($matches === []) {
            $chunks = $this->search->search($project, $embedding, $includeReferences ? $limit : $pool);

            return array_slice($this->filterReferences($chunks, $includeReferences), 0, $limit);
        }

        // Satu embedding, kuota bergilir per artikel. Skor tinggi satu PDF tidak boleh menyingkirkan PDF pembanding.
        $groups = [];
        foreach (array_slice($matches, 0, $limit) as $paperId) {
            $chunks = $this->search->search($project, $embedding, $pool, $paperId);
            foreach ($this->rerank($this->filterReferences($chunks, $includeReferences), $focus) as $rank => $chunk) {
                $groups[$rank][] = $chunk;
            }
        }

        return array_slice(array_merge(...$groups), 0, $limit);
    }

    /**
     * Indeks teks desktop memakai proporsi kata kunci yang cocok. Pertahankan
     * hanya kandidat teratas agar memori tidak tumbuh mengikuti jumlah halaman.
     *
     * @param  Collection<int, Paper>  $papers
     * @param  list<int>  $matches
     * @return list<array<string, mixed>>
     */
    private function retrieveText(ResearchProject $project, Collection $papers, string $focus, array $matches, int $limit, bool $includeReferences): array
    {
        $terms = array_unique(array_filter(explode(' ', $focus), static fn (string $word): bool => mb_strlen($word) >= 2
            && ! in_array($word, ['apa', 'siapa', 'berapa', 'bagaimana', 'yang', 'dari', 'artikel', 'dalam', 'menurut', 'dengan', 'pada', 'dan', 'ini', 'di', 'the', 'and', 'of', 'in', 'is', 'what'], true)));
        if (! $terms && ! $matches) {
            return [];
        }
        $documents = $project->documents()->where('extraction_status', 'indexed')
            ->when($matches, fn ($q) => $q->whereIn('paper_id', array_slice($matches, 0, $limit)))
            ->get(['id', 'paper_id', 'original_filename'])->keyBy('id');
        $chunks = PaperChunk::query()->whereIn('document_id', $documents->keys())
            ->select(['id', 'document_id', 'page_number', 'content'])->lazyById(150);
        $buckets = [];
        foreach ($chunks as $chunk) {
            $document = $documents->get($chunk->document_id);
            if (! $document) {
                continue;
            }
            $paper = $papers->get($document->paper_id);
            $text = $this->normalizeTitle($chunk->content);
            $hits = count(array_intersect($terms, explode(' ', $text)));
            if (! $hits && ! $matches) {
                continue;
            }
            $candidate = [
                'chunk_id' => $chunk->id, 'document_id' => $document->id, 'paper_id' => $document->paper_id,
                'title' => $paper->title ?? $document->original_filename,
                'authors' => $paper->authors ?? [], 'publication_year' => $paper?->publication_year,
                'page_number' => $chunk->page_number, 'content' => $chunk->content,
                'score' => $hits / max(1, count($terms)),
            ];
            if (! $this->filterReferences([$candidate], $includeReferences)) {
                continue;
            }
            $key = $matches ? $document->paper_id : 0;
            $buckets[$key][] = $candidate;
            usort($buckets[$key], static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            if (count($buckets[$key]) > $limit) {
                array_pop($buckets[$key]);
            }
        }

        $groups = [];
        foreach ($buckets as $bucket) {
            foreach ($bucket as $rank => $candidate) {
                $groups[$rank][] = $candidate;
            }
        }

        return array_slice(array_merge(...$groups), 0, $limit);
    }

    /**
     * Judul di daftar pustaka tidak membuktikan temuan penulis. Pertahankan
     * potongan campuran yang masih memuat uraian sebelum daftar pustaka.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @return list<array<string, mixed>>
     */
    private function filterReferences(array $chunks, bool $includeReferences): array
    {
        if ($includeReferences) {
            return $chunks;
        }

        return array_values(array_filter($chunks, static function (array $chunk): bool {
            $text = trim($chunk['content']);
            if (preg_match('/\b(?:references|bibliography|daftar pustaka)\s+/iu', $text, $heading, PREG_OFFSET_CAPTURE)
                && $heading[0][1] > 40) {
                return true;
            }
            $dois = preg_match_all('~\b(?:doi\s*:\s*|doi\.org/)10\.\d{4,9}/~iu', $text);
            $entries = preg_match_all('/\((?:19|20)\d{2}[a-z]?\)\.|\[\d{1,3}\]\s+\p{Lu}\./u', $text);

            return $dois < 3 || $entries < 3;
        }));
    }

    /**
     * Fuse semantic rank with exact terminology and explicit counts. A short
     * candidate pool keeps the number of excerpts sent to the model unchanged.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @return list<array<string, mixed>>
     */
    private function rerank(array $chunks, string $focus): array
    {
        $terms = array_unique(array_filter(explode(' ', $focus), fn (string $term): bool => mb_strlen($term) >= 4
            && ! in_array($term, ['artikel', 'dalam', 'apakah', 'yang', 'dengan', 'dari', 'pada', 'sumber', 'untuk', 'serta', 'this', 'that', 'what', 'with', 'from'], true)));
        $askSample = preg_match('/\b(berapa|jumlah|ukuran|how many|sample size|sampel akhir)\b/u', $focus)
            && preg_match('/\b(sampel|peserta|responden|mahasiswa|pengajar|guru|partisipan|sample|students|participants|respondents)(?:nya)?\b/u', $focus);
        $askMetadata = preg_match('/\b(penerbit|terbit|copyright|license|lisensi|editor|doi|penulis|authors?|publisher|pendanaan|funding|declaration|pernyataan|mengaku)\b/u', $focus);
        $askScale = preg_match('/\b(skala|scale|likert)\b/u', $focus);
        $askAdvice = preg_match('/\b(saran|anjuran|disarankan|dianjurkan|rekomendasi|menyarankan|recommendations?|should|suggestions?)\b/u', $focus);
        $ranks = [];
        foreach ($chunks as $index => $chunk) {
            $text = $this->normalizeTitle($chunk['content']);
            $hits = count(array_intersect($terms, explode(' ', $text)));
            $sample = 0;
            if ($askSample) {
                if (preg_match('/\b(?:final sample|sampel akhir|n\s*=\s*\d+)\b/iu', $chunk['content'])) {
                    $sample = .16;
                } elseif (preg_match('/\b(?!(?:19|20)\d\d\b)\d+\s+(?:(?:university|college|undergraduate|postgraduate|orang)\s+)?(?:students|teachers|participants|respondents|mahasiswa|guru|peserta|responden)\b/iu', $chunk['content'])) {
                    $sample = .10;
                }
            }
            $score = 1 / (5 + $index) + min($hits, 4) * .04 + $sample;
            if ($askScale && preg_match('/\b(?:likert|skala)\b/iu', $text)) {
                $score += preg_match('/\b\d+\s*=\s*\pL/iu', $chunk['content']) ? .24 : .08;
            }
            if ($askAdvice && preg_match('/\b(should|recommend\w*|ought to|sebaiknya|merekomendasikan|menyarankan)\b/iu', $text)) {
                $score += .12;
            }
            // Permintaan informasi terbit tetap dapat mengutamakan bagian administratif PDF.
            if (! $askMetadata && preg_match('/\b(creative commons|conflict of interest|publisher s note|author contributions|copyright|hak cipta)\b/u', $text)) {
                $score -= .22;
            }
            $ranks[$index] = $score;
        }
        arsort($ranks);

        return array_map(fn (int $index): array => $chunks[$index], array_keys($ranks));
    }

    private function normalizeTitle(string $value): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($value)) ?? '');
    }
}
