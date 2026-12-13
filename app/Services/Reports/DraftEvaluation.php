<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\DraftAssessment;
use App\Models\ResearchRun;

/**
 * @phpstan-import-type ReviewClaim from DraftEvidence
 * @phpstan-import-type ReviewReport from DraftEvidence
 */
final readonly class DraftEvaluation
{
    public const QUESTIONS = [
        'relevance' => ['Relevansi jawaban', 'Bagian mana yang menjawab atau melewatkan pertanyaan penelitian?'],
        'clarity' => ['Kejelasan bahasa', 'Kalimat mana yang mudah dipahami atau perlu diperjelas?'],
        'depth' => ['Kedalaman analisis', 'Bagaimana draf membandingkan temuan dan batasan antarartikel?'],
        'gaps' => ['Kualitas celah riset', 'Apakah bukti mendukung celah dan langkah penelitian berikutnya?'],
    ];

    public const SCOPE = 'Tingkat keberhasilan menunjukkan persentase tugas penyusunan tinjauan yang selesai. Perhitungan mencakup tugas yang selesai atau gagal di proyek ini hingga draf ini. Setiap kutipan dihitung sekali meski dirujuk oleh beberapa klaim.';

    /** @var array<string, ReviewClaim> */
    public array $claims;

    /** @var array<int, array{chunk:int, title:string|null, location:string, quote:string, kind:string}> */
    public array $citations;

    public int $reviewerCount;

    /** @var list<DraftAssessment> */
    public array $reviewers;

    /** @var array<string, string> */
    public array $technical;

    /** @var array<string, string> */
    public array $agreement;

    public ?string $example;

    public ?string $question;

    public string $title;

    public function __construct(private ResearchRun $run)
    {
        $report = DraftEvidence::report($run);
        $this->title = $report['title'];
        $this->question = $run->workflow_state['project_snapshot']['research_question'] ?? null;
        $this->citations = DraftEvidence::citations($report);
        $assessments = DraftAssessment::where('run_id', $run->id)->oldest('id')->get();
        $this->claims = $assessments->first()->claims ?? DraftEvidence::claims($report);
        $this->reviewerCount = $assessments->count();
        // Both the page and downloads withhold names, grades and comments until both people finish.
        $this->reviewers = $this->reviewerCount === 2 ? array_values($assessments->all()) : [];
        $this->technical = $this->technicalMetrics();

        $example = null;
        $full = $none = $different = 0;
        if ($this->reviewers) {
            $first = $this->reviewers[0]->ratings;
            $second = $this->reviewers[1]->ratings;
            foreach (array_keys($this->claims) as $key) {
                $a = $first[$key]['grade'];
                $b = $second[$key]['grade'];
                $full += (int) ($a === 'full' && $b === 'full');
                $none += (int) ($a === 'none' && $b === 'none');
                $different += (int) ($a !== $b);
                if ($a !== 'full' || $b !== 'full') {
                    $example ??= $key;
                }
            }
        }
        $this->example = $example;
        $count = count($this->claims);
        $this->agreement = $this->reviewers ? [
            'Didukung penuh oleh keduanya' => self::ratio($full, $count, 'klaim'),
            'Tidak didukung menurut keduanya' => self::ratio($none, $count, 'klaim'),
            'Kesepakatan penilai' => self::ratio($count - $different, $count, 'klaim'),
            'Penilaian berbeda' => self::ratio($different, $count, 'klaim'),
        ] : [];
    }

    private static function ratio(int $value, int $total, string $unit): string
    {
        return $total ? "$value dari $total $unit (".number_format(100 * $value / $total, 1, ',', '.').'%)' : 'Belum tersedia';
    }

    /** @return array<string, string> */
    private function technicalMetrics(): array
    {
        $run = $this->run;
        $counts = ResearchRun::where('project_id', $run->project_id)->where('id', '<=', $run->id)
            ->where('workflow_state->action', 'reviewing')->whereIn('status', ['completed', 'failed'])
            ->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $milliseconds = $run->steps()->where('step_name', 'independent:reviewing')->where('status', 'completed')->value('duration_ms');
        $duration = 'Tidak tercatat';
        if ($milliseconds !== null) {
            $duration = number_format($milliseconds / 1000, 3, ',', '.').' detik';
        } elseif ($run->started_at && $run->finished_at && $run->finished_at->gte($run->started_at)) {
            $duration = $run->started_at->diffInSeconds($run->finished_at).' detik (waktu mulai hingga selesai)';
        }
        $used = array_unique(array_merge(...array_column($this->claims, 'citations')));

        return [
            'Waktu penyusunan draf' => $duration,
            'Keberhasilan penyusunan tinjauan' => self::ratio((int) ($counts['completed'] ?? 0), (int) $counts->sum(), 'tugas'),
            'Kutipan unik yang dirujuk' => count(array_intersect($used, array_keys($this->citations))).' dari '.count($this->citations).' kutipan',
            'Penilaian tersimpan' => $this->reviewerCount.' dari 2 penilai',
        ];
    }

    /** @return ReviewReport */
    public function report(): array
    {
        $scope = [self::SCOPE, 'Dua penilai memeriksa kesesuaian isi klaim dengan bukti secara terpisah.'];
        if (filled($this->question)) {
            array_unshift($scope, $this->question);
        }
        $sections = [[
            'heading' => 'Kinerja penyusunan draf',
            'paragraphs' => $scope,
            'table' => ['headers' => ['Indikator', 'Hasil'], 'rows' => array_map(null, array_keys($this->technical), array_values($this->technical))],
        ]];
        $count = count($this->claims);
        if ($this->reviewers) {
            $sections[] = [
                'heading' => 'Dukungan bukti dan kesepakatan',
                'paragraphs' => [
                    'Setiap kalimat dalam jawaban, sintesis, dan celah riset dinilai berdasarkan kutipan paragrafnya. Dukungan penuh berarti seluruh isi kalimat sesuai dengan bukti. Kesepakatan menghitung klaim yang mendapat nilai sama dari kedua penilai, termasuk jika keduanya memilih “Tidak didukung”.',
                ],
                'table' => ['headers' => ['Indikator', 'Hasil'], 'rows' => array_map(null, array_keys($this->agreement), array_values($this->agreement))],
            ];
            $rows = [];
            foreach ($this->reviewers as $i => $reviewer) {
                $grades = array_count_values(array_column($reviewer->ratings, 'grade'));
                $rows[] = ['Penilai '.($i + 1), ...array_map(fn ($grade) => (string) ($grades[$grade] ?? 0), array_keys(DraftEvidence::GRADES))];
            }
            $sections[] = [
                'heading' => 'Sebaran nilai per penilai',
                'paragraphs' => ["Setiap baris memuat $count klaim dari draf ini."],
                'table' => ['headers' => ['Penilai', ...array_values(DraftEvidence::GRADES)], 'rows' => $rows],
            ];
            foreach ($this->reviewers as $i => $reviewer) {
                $notes = [];
                foreach (self::QUESTIONS as $key => [$label]) {
                    if (filled($reviewer->qualitative[$key] ?? null)) {
                        $notes[] = $label.' — '.$reviewer->qualitative[$key];
                    }
                }
                $sections[] = ['heading' => 'Penilai '.($i + 1).' · '.$reviewer->reviewer, 'paragraphs' => $notes ?: ['Tidak ada catatan umum.']];
            }
        } else {
            $sections[] = ['heading' => 'Penilaian manusia', 'paragraphs' => [
                $count ? "Draf memuat $count klaim. Hasil dan catatan baru tersedia setelah dua penilai selesai." : 'Draf ini belum berisi klaim untuk dinilai.',
            ]];
        }
        $used = [];
        $index = 0;
        foreach ($this->claims as $key => $claim) {
            $references = [];
            foreach ($claim['citations'] as $number) {
                $references[] = '[B'.$number.']';
                $used[$number] = true;
            }
            $paragraphs = [$claim['text'].' '.($references ? implode(' ', $references) : '(tanpa rujukan)')];
            foreach ($this->reviewers as $i => $reviewer) {
                $rating = $reviewer->ratings[$key];
                $paragraphs[] = 'Penilai '.($i + 1).' · '.DraftEvidence::GRADES[$rating['grade']].(filled($rating['note'] ?? null) ? ' — '.$rating['note'] : '');
            }
            $sections[] = ['heading' => 'Klaim '.(++$index).' · '.$claim['section'], 'paragraphs' => $paragraphs];
        }
        if ($used) {
            ksort($used);
            $quotes = [];
            foreach (array_keys($used) as $number) {
                $citation = $this->citations[$number] ?? null;
                $quotes[] = $citation ? $citation['location'].($citation['title'] ? ' · '.$citation['title'] : '').' — '.$citation['quote'] : '[B'.$number.'] Kutipan tidak tersedia.';
            }
            $sections[] = ['heading' => 'Kutipan yang dirujuk', 'paragraphs' => $quotes];
        }

        return ['title' => 'Evaluasi draf tinjauan pustaka', 'subtitle' => $this->title.' · Draf #'.$this->run->id.($this->run->finished_at?->translatedFormat(' · d M Y, H:i') ?? ''), 'sections' => $sections];
    }
}
