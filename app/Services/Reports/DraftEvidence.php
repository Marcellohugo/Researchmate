<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\ResearchRun;
use IntlBreakIterator;

/**
 * @phpstan-type ReviewReport array{title: string, subtitle?: string, sections: list<array{heading: string, paragraphs: list<string>, chunk_ids?: list<int>, table?: array{headers: list<string>, rows: list<list<string>>}}>}
 * @phpstan-type ReviewClaim array{text: string, section: string, citations: array<int, int>}
 */
class DraftEvidence
{
    public const NARRATIVE = ['Jawaban atas pertanyaan penelitian', 'Sintesis temuan antarartikel', 'Celah riset dan langkah berikutnya'];

    public const NO_EVIDENCE = 'Bukti dari koleksi ini belum cukup untuk bagian ini.';

    public const GRADES = ['full' => 'Didukung penuh', 'partial' => 'Didukung sebagian', 'none' => 'Tidak didukung'];

    /**
     * Keep quotations and the archived output intact.
     *
     * @return ReviewReport
     */
    public static function report(ResearchRun $run): array
    {
        abort_unless($run->status === 'completed' && data_get($run->workflow_state, 'action') === 'reviewing', 404);
        $report = $run->workflow_state['reviewing'];
        $english = data_get($run->workflow_state, 'project_snapshot.language') === 'en';
        foreach ($report['sections'] as &$section) {
            if (! in_array($section['heading'], self::NARRATIVE, true)) {
                continue;
            }
            foreach ($section['paragraphs'] as &$text) {
                $text = preg_replace('/ karena status analisisnya adalah [\p{Pi}\p{Pf}\x27\x22`]?insufficient_evidence[\p{Pi}\p{Pf}\x27\x22`]?/iu', ' karena kutipan yang tersedia belum cukup untuk menjawab pertanyaan ini', $text);
                $text = str_replace(['insufficient_evidence', 'not_reported'], $english ? ['insufficient supporting evidence', 'not reported'] : ['bukti belum memadai', 'tidak dilaporkan'], $text);
            }
            unset($text);
        }

        return $report;
    }

    /** Determine only the signals explicit in the quote; the reader judges its meaning in context. */
    private static function kind(string $quote): string
    {
        if (preg_match('/^type\s*:?\s*(opinion|editorial)$/iu', trim($quote))) {
            return 'Jenis publikasi';
        }
        if (preg_match('/\b(?:final sample|sampel akhir|data were collected|questionnaire|interviews? with|kuesioner|wawancara dengan|qualitative design|quantitative approach)\b/iu', $quote)) {
            return 'Metode atau sampel';
        }
        if (preg_match('/\b(should|ought to|we recommend|sebaiknya|hendaknya|kami menyarankan)\b/iu', $quote)) {
            return 'Anjuran atau rekomendasi';
        }
        if (preg_match('/\b(respondents?|participants?|students?|teachers?|responden|peserta|mahasiswa|guru)\s+(?:reported|believed|perceived|agreed|felt|argue|merasa|berpendapat|menyatakan|setuju)\b/iu', $quote)) {
            return 'Persepsi yang dilaporkan';
        }
        if (preg_match('/(?:\b(?:mean score|test score|skor rata-rata|nilai rata-rata)\b.{0,35}\d|\bp\s*[<=>]\s*0[.,]\d)/iu', $quote)) {
            return 'Hasil pengukuran';
        }
        if (preg_match('/\b(we argue|we suggest|may not be able|menurut penulis|kami berpendapat)\b/iu', $quote)) {
            return 'Interpretasi penulis';
        }

        return 'Jenis bukti belum pasti';
    }

    /**
     * @param  ReviewReport  $report
     * @return array<int, array{chunk: int, title: string|null, location: string, quote: string, kind: string}>
     */
    public static function citations(array $report): array
    {
        $sources = collect($report['sections'])->firstWhere('heading', 'Kutipan PDF');
        $rows = collect($report['sections'])->firstWhere('heading', 'Perbandingan artikel')['table']['rows'] ?? [];
        $citations = [];
        foreach ($sources['chunk_ids'] ?? [] as $i => $chunkId) {
            $line = $sources['paragraphs'][$i] ?? '';
            [$location, $quote] = array_pad(explode(' — ', $line, 2), 2, null);
            $title = null;
            if ($quote !== null && preg_match('/Artikel \[(\d+)\]/u', $location, $article)) {
                $title = preg_replace('/^\[\d+\]\s*/', '', $rows[(int) $article[1] - 1][0] ?? '');
            }
            $citations[$i + 1] = [
                'chunk' => $chunkId, 'title' => $title, 'location' => $quote === null ? 'B'.($i + 1) : $location,
                'quote' => $quote ?? $line, 'kind' => self::kind($quote ?? $line),
            ];
        }

        return $citations;
    }

    /**
     * Each sentence is assessed against the references attached to its paragraph in this draft.
     *
     * @param  ReviewReport  $report
     * @return array<string, ReviewClaim>
     */
    public static function claims(array $report): array
    {
        $sentences = IntlBreakIterator::createSentenceInstance('id');
        $claims = [];
        foreach ($report['sections'] as $sectionId => $section) {
            if (! in_array($section['heading'], self::NARRATIVE, true)) {
                continue;
            }
            foreach ($section['paragraphs'] as $line => $paragraph) {
                preg_match_all('/\[B(\d+)\]/', $paragraph, $matches);
                if ($paragraph === self::NO_EVIDENCE) {
                    continue;
                }
                $sentences->setText(trim(preg_replace('/\[B\d+\]/', '', $paragraph)));
                foreach ($sentences->getPartsIterator() as $position => $sentence) {
                    $text = trim($sentence);
                    if ($text !== '') {
                        $key = hash('sha256', $sectionId.'-'.$line.'-'.$position.'-'.$text);
                        $claims[$key] = ['text' => $text, 'section' => $section['heading'], 'citations' => array_unique(array_map('intval', $matches[1]))];
                    }
                }
            }
        }

        return $claims;
    }
}
