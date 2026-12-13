<?php

declare(strict_types=1);

namespace App\Services\Reports;

/**
 * Sinyal bahasa untuk ditinjau manusia. Kutipan yang cocok belum menjamin kebenaran klaim.
 *
 * @phpstan-import-type ReviewReport from DraftEvidence
 */
class DraftChecks
{
    private const TENTATIVE = '/\b(may not be able to|may|might|could|possibly|potentially|likely|suggests?|mungkin|kemungkinan|berpotensi|diduga|dapat saja|belum tentu|mengindikasikan)\b/iu';

    /**
     * @param  array<int, string>  $quotes
     * @return list<string>
     */
    public static function warnings(string $claim, array $quotes): array
    {
        if (! $quotes) {
            return ['Kalimat ini belum memiliki kutipan yang dapat diperiksa.'];
        }
        $warnings = [];
        $evidence = implode("\n", $quotes);
        if (preg_match(self::TENTATIVE, $evidence, $hedge)) {
            foreach (preg_split('/[.!?;]|\b(?:namun|tetapi|sedangkan|but|however|whereas)\b/iu', $claim) ?: [] as $clause) {
                if (preg_match('/\b(tidak (?:dapat|bisa|mampu)|pasti|selalu|terbukti|membuktikan|meningkatkan|menurunkan|menyebabkan|cannot|can not|always|proves?|increases?|reduces?|causes?)\b/iu', $clause, $strong)
                    && ! preg_match(self::TENTATIVE, $clause)
                    && ! preg_match('/\b(apakah|whether|belum jelas|(?:belum|tidak) (?:terbukti|dapat disimpulkan|dapat dipastikan|membuktikan|ada (?:data|bukti)|cukup)|no evidence|does not prove|cannot conclude)\b/iu', $clause)) {
                    $warnings[] = 'Kutipan memakai “'.$hedge[0].'”. Periksa apakah “'.$strong[0].'” terlalu tegas. Pertahankan unsur kemungkinan dalam kesimpulan.';
                    break;
                }
            }
        }
        if (preg_match('/\b(correlat\w+|associat\w+|perceptions?|self-reported|questionnaires?|surveys?|PLS-SEM|korelasi|berhubungan|persepsi|kuesioner|survei)\b/iu', $evidence)) {
            // A qualification in another sentence does not qualify an earlier causal claim.
            foreach (preg_split('/[.!?;]|\b(?:namun|tetapi|sedangkan|but|however|whereas)\b/iu', $claim) ?: [] as $clause) {
                if (preg_match('/\b(menyebabkan|mengakibatkan|meningkatkan|menurunkan|causes?|caused by|leads? to|increases?|reduces?)\b/iu', $clause)
                    && ! preg_match('/\b(tidak|belum|no|not|apakah|whether|berpendapat|meyakini|melaporkan|believe|reported)\b/iu', $clause)) {
                    $warnings[] = 'Ada pernyataan sebab akibat. Periksa apakah penelitian hanya melaporkan hubungan atau persepsi.';
                    break;
                }
            }
        }
        if (preg_match('/\b(?:tidak|belum) ada (?:data|bukti|studi|penelitian) empiris\b/iu', $claim)
            && preg_match('/\b(?:few|limited|scarce|little|sedikit|terbatas)\s+(?:empirical|studies|research|evidence|studi|penelitian)\b/iu', $evidence)) {
            $warnings[] = 'Kutipan menyebut bukti terbatas. Hindari menyatakan bukti sama sekali tidak ada.';
        }
        if (preg_match('/\b((?:belum|tidak) ada (?:penelitian|studi|bukti empiris)|no (?:studies|research|empirical evidence))\b/iu', $claim)
            && ! preg_match('/\b(koleksi|sumber ini|kutipan|artikel (?:ini|yang ditinjau)|tinjauan ini|this (?:review|collection|sample)|these (?:papers|studies)|included studies)\b/iu', $claim)) {
            $warnings[] = 'Batasi pernyataan tentang ketiadaan penelitian pada artikel yang ditinjau. Studi lain mungkin tersedia di luar koleksi.';
        }
        if (preg_match('/\b(?:terbukti|menunjukkan bahwa|menemukan bahwa|meningkatkan|menurunkan|membuktikan|demonstrates?|increases?|reduces?)\b/iu', $claim)
            && ! preg_match('/\b(?:belum|tidak|apakah|whether|no evidence|not)\b/iu', $claim)
            && ! array_filter($quotes, fn (string $q): bool => ! preg_match('/\b(?:(?:study|paper|research) (?:aims? to|explores?|investigates?|examines?)|(?:penelitian|studi) ini (?:bertujuan|mengkaji|meneliti))\b/iu', $q)
                || preg_match('/\b(?:results?|findings?|found|hasil|temuan)\b/iu', $q))) {
            $warnings[] = 'Kutipan menjelaskan tujuan studi. Cantumkan hasil yang mendukung kesimpulan ini.';
        }

        return array_merge($warnings, self::numberWarnings($claim, $quotes));
    }

    /**
     * @param  array<int, string>  $quotes
     * @return list<string>
     */
    public static function numberWarnings(string $claim, array $quotes): array
    {
        $warnings = [];
        $evidence = implode("\n", $quotes);
        $unsupported = array_diff(self::instrumentCounts($claim), self::instrumentCounts($evidence));
        if ($unsupported) {
            $warnings[] = 'Jumlah '.implode(', ', array_unique($unsupported)).' tidak cocok dengan instrumen dalam kutipan. Periksa jumlah butir dan skala pengukuran.';
        }
        $missing = array_diff(self::percentages($claim), self::percentages($evidence));
        if ($missing) {
            $warnings[] = 'Persentase '.implode(', ', array_unique($missing)).' tidak ditemukan dalam kutipan. Periksa angka dan dasar perhitungannya.';
        }
        $samples = array_diff(self::samples($claim), self::samples($evidence));
        if ($samples) {
            $warnings[] = 'Jumlah peserta '.implode(', ', array_unique($samples)).' tidak ditemukan sebagai ukuran sampel pada kutipan. Periksa jumlah dan kelompok peserta.';
        }
        $groups = self::participantGroups($evidence);
        foreach (self::participantGroups($claim) as $number => $labels) {
            if (isset($groups[$number]) && array_diff($labels, $groups[$number])) {
                $warnings[] = 'Periksa atribusi sampel. Jumlah '.$number.' merujuk ke kelompok yang berbeda dalam kutipan.';
            }
        }
        preg_match_all('/\b(?:19|20)\d{2}(?=[a-z]?\b)/iu', $claim, $years);
        foreach (array_unique($years[0]) as $year) {
            if (! preg_match('/\b'.$year.'(?=[a-z]?\b)/iu', $evidence)) {
                $warnings[] = 'Tahun '.$year.' tidak muncul dalam kutipan yang dirujuk. Periksa penulis dan tahun pada sumber asli.';
            }
        }

        return $warnings;
    }

    /** @return list<string> */
    private static function instrumentCounts(string $text): array
    {
        $words = ['satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh',
            'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'];
        $pattern = '/(?<![\pL\d.,])(\d+|'.implode('|', $words).')[\s‐–-]+(items?|butir|points?|poin)(?!\pL)/u';
        $counts = [];
        foreach (preg_split('/[!?;]|[.,](?!\d)/u', mb_strtolower($text)) ?: [] as $clause) {
            if (preg_match('/\b(?:asumsi (?:salah|keliru)|kesalahan asumsi|premis keliru)\b/u', $clause)) {
                continue;
            }
            preg_match_all($pattern, $clause, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($matches as $match) {
                $prefix = substr($clause, 0, $match[0][1]);
                if (preg_match('/\b(?:bukan|not|tidak menggunakan)\s+(?:skala\s+)?$/u', $prefix)) {
                    continue;
                }
                $index = array_search($match[1][0], $words, true);
                $number = $index === false ? $match[1][0] : ($index % 10) + 1;
                $counts[] = $number.(str_starts_with($match[2][0], 'poin') ? ' poin' : ' butir');
            }
        }

        return $counts;
    }

    /** @return array<int, list<string>> */
    private static function participantGroups(string $text): array
    {
        preg_match_all('/\b(\d+)\s+(?:(?:university|college|undergraduate|and|postgraduate|orang|high|school)\s+){0,4}(students?|mahasiswa|siswa|teachers?|pengajar|guru|dosen)\b/iu', $text, $matches, PREG_SET_ORDER);
        $groups = [];
        foreach ($matches as [, $number, $label]) {
            $groups[(int) $number][] = preg_match('/^(student|mahasiswa|siswa)/iu', $label) ? 'student' : 'teacher';
        }

        return $groups;
    }

    /** @return list<string> */
    private static function samples(string $text): array
    {
        preg_match_all('/(?<![\d.,])(?:\b(?:n\s*=\s*|sampel (?:sebanyak |berjumlah )?|sample (?:size )?of )\K\d+\b|\b\d+(?=\s+(?:(?:university|college|undergraduate|and|postgraduate|orang|high|school)\s+){0,4}(?:participants?|teachers?|students?|respondents?|mahasiswa|siswa|guru|dosen|pengajar|peserta|responden)\b))/iu', $text, $matches);

        return $matches[0];
    }

    /** @return list<string> */
    private static function percentages(string $text): array
    {
        preg_match_all('/\b(\d+(?:[.,]\d+)?)\s*(?:%|persen\b|percent\b)/iu', $text, $matches);

        return array_map(fn (string $value): string => str_replace('.', ',', $value).'%', $matches[1]);
    }

    /**
     * @param  ReviewReport  $report
     * @return array<int, array<int, list<string>>>
     */
    public static function inspect(array $report): array
    {
        $citations = DraftEvidence::citations($report);
        $flags = [];
        foreach ($report['sections'] as $sectionId => $section) {
            if (! in_array($section['heading'], DraftEvidence::NARRATIVE, true)) {
                continue;
            }
            foreach ($section['paragraphs'] as $line => $paragraph) {
                if ($paragraph === DraftEvidence::NO_EVIDENCE) {
                    continue;
                }
                preg_match_all('/\[B(\d+)\]/', $paragraph, $matches);
                $refs = array_intersect_key($citations, array_flip($matches[1]));
                $warnings = self::warnings($paragraph, array_column($refs, 'quote'));
                if ($refs && array_diff($matches[1], array_keys($refs))) {
                    $warnings[] = 'Sebagian nomor kutipan tidak ditemukan di draf ini.';
                }
                if ($warnings) {
                    $flags[$sectionId][$line] = $warnings;
                }
            }
        }

        return $flags;
    }

    /**
     * @param  ReviewReport  $report
     * @return ReviewReport
     */
    public static function forDownload(array $report): array
    {
        $notes = [];
        foreach (self::inspect($report) as $id => $section) {
            foreach ($section as $line => $warnings) {
                $notes[] = $report['sections'][$id]['heading'].', paragraf '.($line + 1).'. '.implode(' ', $warnings);
            }
        }
        if ($notes) {
            $report['sections'][] = ['heading' => 'Catatan pemeriksaan otomatis', 'paragraphs' => $notes];
        }

        return $report;
    }
}
