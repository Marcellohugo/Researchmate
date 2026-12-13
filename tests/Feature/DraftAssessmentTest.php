<?php

namespace Tests\Feature;

use App\Models\DraftAssessment;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use App\Services\Reports\DraftEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Smalot\PdfParser\Parser;
use Tests\TestCase;
use ZipArchive;

class DraftAssessmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewers_rate_the_same_sentences_independently_and_results_explain_the_denominator(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $project->runs()->create(['status' => 'completed', 'workflow_state' => [
            'action' => 'reviewing', 'paper_ids' => [], 'reviewing' => ['title' => 'Draf uji', 'sections' => [
                ['heading' => 'Cakupan tinjauan', 'paragraphs' => ['Apa dampaknya?', 'Satu artikel dianalisis.']],
                ['heading' => 'Jawaban atas pertanyaan penelitian', 'paragraphs' => ["Penulis menganjurkan etika AI. Dampak belum terukur karena status analisisnya adalah 'insufficient_evidence'. [B1]"]],
                ['heading' => 'Celah riset dan langkah berikutnya', 'paragraphs' => ['Bukti dari koleksi ini belum cukup untuk bagian ini.']],
                ['heading' => 'Kutipan PDF', 'paragraphs' => ['[B1] Artikel [1], halaman 3 — Institutions should prioritize AI ethics.'], 'chunk_ids' => [99999]],
            ]],
        ]]);
        $url = route('projects.reviews.assessments', [$project, $run]);
        $this->actingAs($project->user);
        $this->get(route('projects.reviews.show', [$project, $run]))->assertOk()->assertSee('Anjuran atau rekomendasi')
            ->assertSee('halaman 3')->assertSee('Indikasi dari teks')->assertSee('Cuplikan ini sudah tidak tersedia')
            ->assertDontSee('analysis=pending')->assertSee($url)->assertDontSee('insufficient_evidence');
        $pending = Paper::create(['title' => 'Artikel baru']);
        $project->papers()->attach($pending);
        $this->get(route('projects.reviews.show', [$project, $run]))->assertOk()
            ->assertSee('Lihat 1 artikel yang belum dianalisis')
            ->assertSee(route('projects.show', [$project, 'analysis' => 'pending']).'#project-literature');
        $this->get(route('projects.show', [$project, 'analysis' => 'pending']))->assertOk()
            ->assertSee("status: 'pending'", false)->assertSee('data-analysis="pending"', false);
        $this->get($url)->assertOk()->assertSee('Penilai 1 dari 2')->assertSee('2 kalimat');
        [$first, $second] = array_keys(DraftEvidence::claims(DraftEvidence::report($run)));
        $ratings = [$first => ['grade' => 'full'], $second => ['grade' => 'none', 'note' => 'Kutipan hanya menganjurkan perubahan kurikulum.']];
        $this->post($url, ['reviewer' => 'A', 'ratings' => [$first => ['grade' => 'full']]])->assertSessionHasErrors('ratings');
        $this->post($url, ['reviewer' => 'A', 'ratings' => [$second => ['grade' => 'partial']] + $ratings])->assertSessionHasErrors("ratings.$second.note");
        $this->post($url, ['reviewer' => 'A', 'ratings' => $ratings])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->get($url)->assertSee('Penilai 2 dari 2')->assertDontSee($ratings[$second]['note'])->assertDontSee('Hasil dua penilai');
        $this->post($url, ['reviewer' => ' a ', 'ratings' => $ratings])->assertSessionHasErrors('reviewer');
        $ratings[$second] = ['grade' => 'partial', 'note' => 'Ada anjuran, tetapi belum ada pengukuran.'];
        $this->post($url, ['reviewer' => 'B', 'ratings' => $ratings])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->get($url)->assertSee('1 dari 2 klaim (50,0%)')->assertSee('Penilaian berbeda')->assertSee('Lihat contoh klaim')
            ->assertSee('Kutipan hanya menganjurkan perubahan kurikulum.')->assertSee('Ada anjuran, tetapi belum ada pengukuran.');
        $this->post($url, ['reviewer' => 'C', 'ratings' => $ratings])->assertSessionHasErrors('reviewer');
        $this->assertSame(2, DraftAssessment::count());
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->post($url, ['reviewer' => 'C', 'ratings' => $ratings])->assertForbidden();
        $other = ResearchProject::factory()->create();
        $this->actingAs($other->user)->get(route('projects.reviews.assessments', [$other, $run]))->assertNotFound();
        $this->assertStringContainsString('insufficient_evidence', $run->fresh()->workflow_state['reviewing']['sections'][1]['paragraphs'][0]);
    }

    public function test_repeated_sentences_count_as_separate_claims_with_their_paragraph_sources(): void
    {
        $claims = DraftEvidence::claims(['title' => 'Draf', 'sections' => [
            ['heading' => 'Sintesis temuan antarartikel', 'paragraphs' => ['Kalimat sama. Kalimat sama. [B1] [B2]']],
        ]]);

        $this->assertCount(2, $claims);
        foreach ($claims as $claim) {
            $this->assertSame('Kalimat sama.', $claim['text']);
            $this->assertSame([1, 2], $claim['citations']);
        }
    }

    public function test_technical_metrics_are_scoped_to_this_draft_and_downloads_preserve_blind_grading(): void
    {
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $failed = ['status' => 'failed', 'workflow_state' => ['action' => 'reviewing']];
        $other->runs()->create($failed);
        $project->runs()->create($failed);
        $project->runs()->create(['status' => 'cancelled', 'workflow_state' => ['action' => 'reviewing']]);
        $project->runs()->create(['status' => 'failed', 'workflow_state' => ['action' => 'analyzing']]);
        $run = $project->runs()->create(['status' => 'completed', 'workflow_state' => [
            'action' => 'reviewing', 'project_snapshot' => ['research_question' => 'Apa dampaknya?'],
            'reviewing' => ['title' => 'Draf awal', 'sections' => [
                ['heading' => 'Jawaban atas pertanyaan penelitian', 'paragraphs' => ['Studi mengukur minat. Efeknya pasti besar. [B1]']],
                ['heading' => 'Kutipan PDF', 'paragraphs' => ['[B1] Artikel [1], halaman 3 — Interest was measured.', '[B2] Artikel [1], halaman 6 — Unused passage.'], 'chunk_ids' => [1, 2]],
            ]],
        ]]);
        $run->steps()->create(['agent_name' => 'literature-review', 'step_name' => 'independent:reviewing', 'status' => 'completed', 'duration_ms' => 12345]);
        $project->runs()->create($failed);
        $url = route('projects.reviews.assessments', [$project, $run]);
        $pdf = route('projects.reviews.assessments.download', [$project, $run, 'pdf']);
        $docx = route('projects.reviews.assessments.download', [$project, $run, 'docx']);
        $this->actingAs($project->user);
        $this->get($url)->assertOk()->assertSee('Unduh evaluasi')->assertSee('Catatan kualitatif')
            ->assertSee('12,345 detik')->assertSee('1 dari 2 tugas (50,0%)')->assertSee('1 dari 2 kutipan')
            ->assertSee('0 dari 2 penilai')->assertDontSee('Kesepakatan penilai');

        [$first, $second] = array_keys(DraftEvidence::claims(DraftEvidence::report($run)));
        // The form submission order must not alter the claim-note association in the report.
        $ratings = [$second => ['grade' => 'none', 'note' => 'Tidak menyebut ukuran efek.'], $first => ['grade' => 'full']];
        $input = ['reviewer' => 'PenilaiRahasia', 'ratings' => $ratings];
        $this->post($url, $input + ['qualitative' => ['unknown' => 'invalid']])->assertSessionHasErrors('qualitative');
        $this->post($url, $input + ['qualitative' => ['depth' => str_repeat('x', 1001)]])->assertSessionHasErrors('qualitative.depth');
        $this->post($url, $input + ['qualitative' => ['depth' => 'Batasan & metode kurang jelas.']])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Penilai 2 dari 2')->assertDontSee('PenilaiRahasia')->assertDontSee('Batasan & metode');
        $partial = $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload("evaluasi-draf-{$project->id}-{$run->id}.pdf");
        $text = (new Parser)->parseContent($partial->getContent())->getText();
        $this->assertStringContainsString('1 dari 2 penilai', $text);
        foreach (['PenilaiRahasia', 'Batasan', 'ukuran efek', 'Kesepakatan penilai'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }
        $this->post($url, ['reviewer' => 'R2', 'ratings' => $ratings])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Kesepakatan penilai')->assertSee('2 dari 2 klaim (100,0%)')
            ->assertSee('Tidak didukung menurut keduanya')->assertSee('1 dari 2 klaim (50,0%)')->assertSee('Batasan & metode kurang jelas.');
        $response = $this->get($docx)->assertOk()->assertDownload("evaluasi-draf-{$project->id}-{$run->id}.docx");
        $path = tempnam(sys_get_temp_dir(), 'evaluasi-');
        try {
            file_put_contents($path, $response->getContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            $doc = new \DOMDocument;
            $this->assertTrue($doc->loadXML($xml));
            $text = $doc->textContent;
            foreach (['Apa dampaknya?', '1 dari 2 tugas (50,0%)', '2 dari 2 klaim (100,0%)', 'Kedalaman analisis', 'Batasan & metode kurang jelas.', 'PenilaiRahasia', 'Interest was measured.'] as $expected) {
                $this->assertStringContainsString($expected, $text);
            }
            $this->assertStringNotContainsString('Unused passage.', $text);
            $this->assertMatchesRegularExpression('/Studi mengukur minat.*Didukung penuh.*Efeknya pasti besar.*Tidak menyebut ukuran efek/s', $text);
        } finally {
            unlink($path);
        }

        $this->actingAs($other->user)->get($docx)->assertForbidden();
        $this->get(route('projects.reviews.assessments.download', [$other, $run, 'pdf']))->assertNotFound();
    }

    public function test_empty_narrative_draft_does_not_claim_a_human_score_or_invent_a_duration(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $project->runs()->create(['status' => 'completed', 'workflow_state' => [
            'action' => 'reviewing', 'reviewing' => ['title' => 'Kosong', 'sections' => []],
        ]]);
        $this->actingAs($project->user)->get(route('projects.reviews.assessments', [$project, $run]))
            ->assertOk()->assertSee('Tidak tercatat')->assertSee('Draf ini belum berisi klaim')
            ->assertDontSee('Kesepakatan penilai')->assertDontSee('Simpan penilaian');
    }
}
