<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\PaperChunk;
use App\Models\ResearchProject;
use App\Services\Academic\OpenAlexService;
use App\Services\Academic\ProjectPaperMetadata;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Aturan tetap memilih alat baca lokal. Proyek harus berasal dari konteks percakapan yang sudah diotorisasi. */
final class OfflineToolRouter
{
    public const TOOLS = ['normalize_doi', 'count_project_papers', 'list_project_papers', 'search_paper_titles', 'search_pdf_text'];

    public function supports(string $prompt): bool
    {
        return $this->doiArgument($prompt) !== null || $this->projectCall($prompt) !== null;
    }

    /** @return array{tool: string, arguments: array{doi: string}, result: array{doi: ?string}} */
    public function normalizeDoi(string $prompt): array
    {
        $doi = $this->doiArgument($prompt) ?? throw new InvalidArgumentException('Masukkan satu DOI atau ketik “Normalisasi DOI 10.1234/ABC”.');

        return [
            'tool' => 'normalize_doi',
            'arguments' => ['doi' => $doi],
            'result' => ['doi' => OpenAlexService::normalizeDoi($doi)],
        ];
    }

    /** @return array{tool: string, arguments: array<string, string>, result: array<string, mixed>} */
    public function run(string $prompt, ?ResearchProject $project = null): array
    {
        if ($project === null || $this->doiArgument($prompt) !== null) {
            return $this->normalizeDoi($prompt);
        }

        $call = $this->projectCall($prompt)
            ?? throw new InvalidArgumentException('Perintah luring belum dikenali. Coba “Hitung jumlah artikel”, “Tampilkan koleksi”, “Cari artikel tentang AI”, “Cari kata pendidikan dalam PDF”, atau “Normalisasi DOI 10.1234/ABC”.');

        $result = match ($call['tool']) {
            'count_project_papers' => ['count' => $project->projectPapers()->count()],
            'list_project_papers' => $this->papers($project),
            'search_paper_titles' => $this->papers($project, $call['arguments']['query']),
            'search_pdf_text' => $this->pdfMatches($project, $call['arguments']['query']),
        };

        return $call + ['result' => $result];
    }

    /** @return array{tool: 'count_project_papers'|'list_project_papers'|'search_paper_titles'|'search_pdf_text', arguments: array<string, string>}|null */
    private function projectCall(string $prompt): ?array
    {
        if (mb_strlen($prompt) > 500 || preg_match('/[\v\x00]/u', $prompt)) {
            return null;
        }
        $prompt = trim($prompt);
        if (preg_match('~\A(?:tampilkan|lihat)\h+(?:semua\h+)?(?:koleksi(?:\h+artikel)?|artikel)[.?!]?\z~iu', $prompt)) {
            return ['tool' => 'list_project_papers', 'arguments' => []];
        }
        if (preg_match('~\A(?:hitung|berapa)\h+(?:jumlah\h+)?artikel(?:\h+(?:di|dalam)\h+(?:koleksi|proyek)(?:\h+ini)?)?[.?!]?\z~iu', $prompt)) {
            return ['tool' => 'count_project_papers', 'arguments' => []];
        }
        foreach ([
            'search_paper_titles' => '~\Acari\h+artikel\h+(?:tentang|berjudul)\h+(.+)\z~iu',
            'search_pdf_text' => '~\Acari\h+(?:kata|teks|frasa)\h+(.+?)\h+(?:di|dalam)\h+pdf[.?!]?\z~iu',
        ] as $tool => $pattern) {
            if (preg_match($pattern, $prompt, $match)) {
                $query = Str::squish($match[1]);

                return $query === '' ? null : ['tool' => $tool, 'arguments' => ['query' => $query]];
            }
        }

        return null;
    }

    private function doiArgument(string $prompt): ?string
    {
        if (mb_strlen($prompt) > 500 || preg_match('/[\v\x00]/u', $prompt)) {
            return null;
        }
        $prompt = trim($prompt);
        if (preg_match('~\A(?:(?:normalisasi|rapikan)\h+)?doi(?:\h*:\h*|\h+)(.+)\z~iu', $prompt, $match) === 1) {
            $doi = $match[1];
        } elseif (preg_match('~\A(?:10\.\d{4,9}/|https?://(?:dx\.)?doi\.org/)~i', $prompt) === 1) {
            $doi = $prompt;
        } else {
            return null;
        }

        if (mb_strlen($doi) > 255 || preg_match('~[\s\p{Cc}]~u', $doi) !== 0 || preg_match('~[,;](?:https?://(?:dx\.)?doi\.org/)?10\.\d{4,9}/~i', $doi)) {
            return null;
        }

        return $doi;
    }

    /** @return array{count: int, papers: list<array<string, mixed>>} */
    private function papers(ResearchProject $project, ?string $query = null): array
    {
        $papers = app(ProjectPaperMetadata::class)->forProject($project)->sortKeys();
        if ($query !== null) {
            $papers = $papers->filter(fn ($paper) => mb_stripos(Str::squish($paper->title), $query) !== false);
        }

        return [
            'count' => $papers->count(),
            'papers' => array_values($papers->take(10)->map(fn ($paper) => $paper->only('id', 'title', 'publication_year'))->all()),
        ];
    }

    /** @return array{matches: list<array<string, mixed>>} */
    private function pdfMatches(ResearchProject $project, string $query): array
    {
        $documents = $project->documents()->where('extraction_status', 'indexed')
            ->get(['id', 'paper_id', 'original_filename'])->keyBy('id');
        $chunks = PaperChunk::query()->whereIn('document_id', $documents->keys())
            ->select(['id', 'document_id', 'page_number', 'content'])->lazyById(200);

        // Pencocokan literal Unicode tetap sama di PostgreSQL dan SQLite. Lewati pengulangan pada halaman yang sama.
        $matches = [];
        foreach ($chunks as $chunk) {
            $key = $chunk->document_id.'-'.($chunk->page_number ?? 'chunk'.$chunk->id);
            if (isset($matches[$key])) {
                continue;
            }
            $excerpt = Str::excerpt(Str::squish($chunk->content), $query, ['radius' => 85]);
            if ($excerpt === null) {
                continue;
            }
            $document = $documents[$chunk->document_id];
            $matches[$key] = [
                'chunk_id' => $chunk->id,
                'document_id' => $chunk->document_id,
                'paper_id' => $document->paper_id,
                'page_number' => $chunk->page_number,
                'filename' => $document->original_filename,
                'excerpt' => $excerpt,
            ];
            if (count($matches) === 5) {
                break;
            }
        }

        return ['matches' => array_values($matches)];
    }

    /** @param array{tool: string, arguments: array<string, string>, result: array<string, mixed>} $execution */
    public function answer(array $execution): string
    {
        $result = $execution['result'];
        if ($execution['tool'] === 'normalize_doi') {
            return $result['doi'] === null
                ? 'Format DOI tidak valid. Contoh DOI yang benar adalah 10.1234/ABC.'
                : 'DOI setelah normalisasi adalah '.$result['doi'];
        }
        if ($execution['tool'] === 'count_project_papers') {
            return 'Koleksi proyek ini berisi '.$result['count'].' artikel.';
        }

        $query = $execution['arguments']['query'] ?? null;
        if ($execution['tool'] === 'search_pdf_text') {
            if ($result['matches'] === []) {
                return 'Teks “'.$query.'” tidak ditemukan dalam cuplikan PDF yang sudah terindeks di proyek ini.';
            }
            $lines = ['Cuplikan yang memuat “'.$query.'” dalam PDF proyek (maksimal 5 cuplikan)'];
            foreach ($result['matches'] as $match) {
                $page = $match['page_number'] === null ? '' : ', halaman '.$match['page_number'];
                $lines[] = $match['filename'].$page."\n“".$match['excerpt'].'”';
            }

            return implode("\n\n", $lines);
        }

        if ($result['papers'] === []) {
            return $query === null ? 'Koleksi proyek ini masih kosong.' : 'Tidak ada judul artikel yang memuat “'.$query.'” dalam proyek ini.';
        }
        $lines = [$query === null ? 'Koleksi proyek ini' : 'Judul yang memuat “'.$query.'”'];
        foreach ($result['papers'] as $index => $paper) {
            $year = $paper['publication_year'] === null ? '' : ' ('.$paper['publication_year'].')';
            $lines[] = ($index + 1).'. '.$paper['title'].$year;
        }
        if ($result['count'] > count($result['papers'])) {
            $lines[] = 'Menampilkan 10 dari '.$result['count'].' artikel.';
        }

        return implode("\n", $lines);
    }
}
