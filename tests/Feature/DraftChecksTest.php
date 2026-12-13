<?php

namespace Tests\Feature;

use App\Agents\LiteratureReviewAgent;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\AI\AgentContext;
use App\Services\AI\OllamaService;
use App\Services\Reports\DraftChecks;
use App\Services\Reports\DraftEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\GatewayFixture;
use Tests\TestCase;

class DraftChecksTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_comparison_is_recovered_with_one_citation_per_article_and_unsupported_counts_are_omitted(): void
    {
        $project = ResearchProject::factory()->create();
        $ids = $articles = [];
        foreach (['Structured interviews with 12 students.', 'Survey data for 320 university students.'] as $i => $quote) {
            $paper = Paper::create(['title' => 'Paper '.$i]);
            $project->papers()->attach($paper);
            $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'sample.pdf',
                'storage_path' => 'sample.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100,
                'file_hash' => hash('sha256', $quote), 'extraction_status' => 'indexed']);
            $chunk = $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => $quote]);
            $ids[] = $project->analyses()->create(['paper_id' => $paper->id, 'analysis_model' => 'test', 'evidence_level' => 'full_text',
                'structured_analysis' => ['evidence_references' => [['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => $quote]]]])->id;
            $articles[] = $paper->id;
        }
        $run = $project->runs()->create(['status' => 'reviewing', 'workflow_state' => ['action' => 'reviewing', 'execution_mode' => 'independent',
            'paper_ids' => $articles, 'project_snapshot' => $project->only('title', 'research_question')]]);
        Http::fake([OllamaService::ENDPOINT => function (Request $request) {
            $input = json_decode($request['messages'][1]['content'], true);
            if (isset($input['pairs'])) {
                $pair = $input['pairs']['pair1'];
                $this->assertEmpty(array_intersect_key($pair['left'], $pair['right']));
                $reply = ['pair1' => ['text' => 'Wawancara berbeda dari survei (A1 B1, A2 B2).',
                    'left' => array_key_first($pair['left']), 'right' => array_key_first($pair['right'])]];
            } elseif (isset($input['claims'])) {
                $reply = ['gaps0' => 'Tetap ada 428 responden.'];
            } else {
                $statement = ['text' => 'Wawancara dengan 12 mahasiswa.', 'sources' => ['A1 B1']];
                $reply = ['answer' => [$statement], 'synthesis' => [$statement],
                    'gaps' => [['text' => 'Ada 428 responden.', 'sources' => ['A2 B2']]]];
            }

            return Http::response(GatewayFixture::chat(json_encode($reply)));
        }]);
        $result = app(LiteratureReviewAgent::class)->execute(new AgentContext($project, $run, ['analysis_ids' => $ids, 'collection_count' => 2]));
        Http::assertSentCount(3);
        $this->assertSame(['Wawancara dengan 12 mahasiswa. [B1]'], $result->output['sections'][1]['paragraphs']);
        $this->assertSame(['Wawancara berbeda dari survei. [B1] [B2]'], $result->output['sections'][2]['paragraphs']);
        $this->assertSame([DraftEvidence::NO_EVIDENCE], $result->output['sections'][3]['paragraphs']);
    }

    private const QUOTE = 'AI systems may not be able to provide the same level of personal insight and guidance.';

    private const CLAIM = 'AI tidak dapat memberikan bimbingan yang setara.';

    private const REVISED = 'AI mungkin belum mampu memberikan bimbingan yang setara.';

    public function test_hints_only_flag_indications_of_overstatement_and_missing_figures(): void
    {
        $this->assertCount(1, DraftChecks::warnings(self::CLAIM, [self::QUOTE]));
        $this->assertSame([], DraftChecks::warnings(self::REVISED, [self::QUOTE]));
        $this->assertSame([], DraftChecks::warnings('Uji ini belum membuktikan efeknya.', [self::QUOTE]));
        $this->assertSame([], DraftChecks::warnings('Tidak ada data pengukuran yang membuktikan efek tersebut.', [self::QUOTE]));
        $this->assertSame([], DraftChecks::warnings('Belum jelas apakah AI meningkatkan keterampilan.', [self::QUOTE]));
        $this->assertCount(1, DraftChecks::warnings('Tidak ada penelitian yang mengukur pengaruhnya.', [self::QUOTE]));
        $this->assertSame([], DraftChecks::warnings('Dalam koleksi ini belum ada penelitian yang mengukur pengaruhnya.', [self::QUOTE]));
        $this->assertCount(1, DraftChecks::warnings('AI tidak dapat memberikan panduan. Belum jelas apakah kinerjanya meningkat.', [self::QUOTE]));
        $this->assertCount(1, DraftChecks::warnings('Penggunaan AI menyebabkan kenaikan.', ['A correlation was observed.']));
        $this->assertCount(1, DraftChecks::warnings('Penggunaan AI meningkatkan hasil belajar.', ['The survey measured learning outcomes.']));
        $this->assertSame([], DraftChecks::warnings('Responden berpendapat AI meningkatkan hasil belajar.', ['The survey measured learning outcomes.']));
        $this->assertCount(1, DraftChecks::warnings('Peningkatan 20%.', ['Only 120% of baseline.']));
        $this->assertSame([], DraftChecks::warnings('Peningkatan 10,5 persen.', ['An increase of 10.5%.']));
        $this->assertCount(1, DraftChecks::warnings('Menurut Roll dan Wylie (2016), teknologi mendukung kolaborasi.', ['A study published in 2024.']));
        $this->assertSame([], DraftChecks::warnings('Roll dan Wylie (2016) membahas kolaborasi.', ['Roll & Wylie (2016a) observed collaboration.']));
        $this->assertCount(1, DraftChecks::warnings('Pernyataan tanpa bukti.', []));
    }

    public function test_instrument_units_and_strength_of_evidence_are_checked_separately(): void
    {
        $quotes = ['A five-point Likert scale, 7 items for engagement, 12 items for practice.'];
        $this->assertSame([], DraftChecks::numberWarnings('Skala lima poin, bukan tujuh poin. Ada 7 butir untuk keterlibatan.', $quotes));
        $this->assertNotEmpty(DraftChecks::numberWarnings('Skala 7 poin.', $quotes));
        $this->assertNotEmpty(DraftChecks::numberWarnings('Ada 2 butir.', $quotes));
        $this->assertNotEmpty(DraftChecks::numberWarnings('Skala 5 poin dan 28 butir.', $quotes));
        $this->assertNotEmpty(DraftChecks::warnings('AI meningkatkan hasil belajar. Sampel belum representatif.', ['A questionnaire was used.']));
        $this->assertNotEmpty(DraftChecks::warnings('Dalam koleksi ini tidak ada data empiris.', ['There are few empirical studies on this issue.']));
    }

    public function test_study_aims_and_numbers_do_not_substitute_for_measured_results(): void
    {
        $sample = 'The final sample consisted of 384 undergraduate and postgraduate students and 144 teachers.';
        $this->assertSame([], DraftChecks::warnings('Survei mencakup 384 mahasiswa dan 144 pengajar.', [$sample]));
        $this->assertCount(2, DraftChecks::warnings('Survei mencakup 384 dosen dan 144 mahasiswa.', [$sample]));
        $this->assertSame([], DraftChecks::warnings('Kelompok pertama berisi 384 peserta.', [$sample]));
        $this->assertSame([], DraftChecks::warnings('Ada 12 mahasiswa.', ['Interviewed 12 university students.']));
        $this->assertCount(1, DraftChecks::warnings('Survei terhadap 84 peserta.', [$sample]));
        $this->assertCount(1, DraftChecks::warnings('Sampel sebanyak 320 mahasiswa.', ['320% improvement in a group of 12 students.']));
        $this->assertCount(1, DraftChecks::warnings('Survei (n = 50) di kampus.', [$sample]));
        $aim = 'This paper explores the potential of technology in education.';
        $this->assertCount(1, DraftChecks::warnings('AI meningkatkan hasil belajar.', [$aim]));
        $this->assertSame([], DraftChecks::warnings('AI meningkatkan hasil belajar.', [$aim, 'Results show increased scores.']));
        $this->assertSame([], DraftChecks::warnings('Penulis mengkaji apakah AI meningkatkan hasil belajar.', [$aim]));
    }

    public function test_history_is_private_and_flags_in_the_reader_and_download_do_not_rewrite_archived_claims(): void
    {
        $project = ResearchProject::factory()->create();
        $first = $this->draft($project, self::CLAIM);
        $second = $this->draft($project, self::REVISED);
        $other = $this->draft(ResearchProject::factory()->create(), 'Klaim dari proyek lain.');
        $failed = $project->runs()->create(['status' => 'failed', 'workflow_state' => ['action' => 'reviewing']]);
        $url = route('projects.reviews.show', [$project, $second]);
        $old = route('projects.reviews.show', [$project, $first]);
        $this->actingAs($project->user);
        $this->get($old)->assertOk()->assertSee('1 paragraf perlu ditinjau')->assertSee('terlalu tegas');
        $this->get($old.'/markdown')->assertOk()->assertSee('Catatan pemeriksaan otomatis')->assertSee(self::CLAIM);
        $this->get($url)->assertOk()->assertSee('Riwayat draf')->assertSee('Versi 2')->assertDontSee('terlalu tegas');
        $this->get($url.'?compare='.$first->id)->assertOk()->assertSee('Versi 1 → Versi 2')
            ->assertSee(self::CLAIM)->assertSee(self::REVISED)->assertDontSee('Klaim dari proyek lain.');
        foreach ([$failed, $other, $second] as $invalid) {
            $this->get($url.'?compare='.$invalid->id)->assertNotFound();
        }
        $this->assertSame($first->workflow_state, $first->fresh()->workflow_state);
    }

    public function test_matrix_only_compares_available_full_text_analyses(): void
    {
        $project = ResearchProject::factory()->create();
        $url = route('projects.show', $project);
        $this->actingAs($project->user);
        foreach (['full_text', 'needs_human_review', 'full_text'] as $index => $level) {
            $paper = Paper::create(['title' => 'Analisis '.$index]);
            $project->papers()->attach($paper);
            $analysis = $project->runs()->create(['status' => 'completed', 'workflow_state' => [
                'execution_mode' => 'independent', 'action' => 'analyzing', 'paper_ids' => [$paper->id],
            ]]);
            $project->analyses()->create(['run_id' => $analysis->id, 'paper_id' => $paper->id, 'analysis_model' => 'test',
                'evidence_level' => $level, 'structured_analysis' => ['methodology' => 'Metode '.$index]]);
            if ($index < 2) {
                $this->get($url)->assertOk()->assertDontSee('id="project-matrix"', false);
            }
        }
        $page = $this->get($url)->assertOk()->assertSee('Aspek perbandingan')->assertSee('2 siap');
        $matrix = explode('</details>', explode('id="project-matrix"', $page->getContent())[1])[0];
        $this->assertStringContainsString('Metode 0', $matrix);
        $this->assertStringContainsString('Metode 2', $matrix);
        $this->assertStringNotContainsString('Metode 1', $matrix);
    }

    public function test_only_flagged_text_is_revised_and_the_evidence_id_cannot_change(): void
    {
        $project = ResearchProject::factory()->create(['keywords' => 'guidance']);
        $paper = Paper::create(['title' => 'Peran pendidik']);
        $project->papers()->attach($paper);
        $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'uji.pdf',
            'storage_path' => 'uji.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', 'uji'), 'extraction_status' => 'indexed']);
        $quotes = array_map(fn ($i) => 'Keterangan lain nomor '.$i, range(1, 12));
        $quotes[5] = self::QUOTE;
        $chunk = $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => implode(' ', $quotes)]);
        $refs = array_map(fn ($quote) => ['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => $quote], $quotes);
        $analysis = $project->analyses()->create(['paper_id' => $paper->id, 'analysis_model' => 'test',
            'evidence_level' => 'full_text', 'structured_analysis' => ['evidence_references' => $refs]]);
        $run = $project->runs()->create(['status' => 'reviewing', 'workflow_state' => ['action' => 'reviewing', 'execution_mode' => 'independent',
            'paper_ids' => [$paper->id], 'project_snapshot' => $project->only('title', 'research_question')]]);
        Http::fake([OllamaService::ENDPOINT => function (Request $request) {
            $input = json_decode($request['messages'][1]['content'], true);
            if (isset($input['claims'])) {
                $this->assertSame(['answer0', 'answer1'], array_keys($input['claims']));
                $this->assertSame([self::QUOTE], $input['claims']['answer0']['quotes']);
                $reply = ['answer0' => self::REVISED, 'answer1' => 'Pengganti tidak sah [B1]'];
            } else {
                $quotes = $input['data']['sources'][0]['quotes'];
                $this->assertCount(6, $quotes);
                $key = array_search(self::QUOTE, $quotes, true);
                $this->assertIsString($key);
                $reply = ['answer' => [['text' => self::CLAIM, 'sources' => [$key]], ['text' => self::CLAIM, 'sources' => [$key]]],
                    'synthesis' => [], 'gaps' => [['text' => 'Evaluasi lanjutan diperlukan.', 'sources' => [$key]]]];
            }

            return Http::response(GatewayFixture::chat(json_encode($reply)));
        }]);
        $result = app(LiteratureReviewAgent::class)->execute(new AgentContext($project, $run, ['analysis_ids' => [$analysis->id], 'collection_count' => 1]));
        Http::assertSentCount(2);
        $this->assertSame([self::REVISED.' [B6]', self::CLAIM.' [B6]'], $result->output['sections'][1]['paragraphs']);
        $this->assertSame([1], array_keys(DraftChecks::inspect($result->output)[1]));
        $this->assertSame(['Evaluasi lanjutan diperlukan. [B6]'], $result->output['sections'][3]['paragraphs']);
    }

    private function draft(ResearchProject $project, string $claim): ResearchRun
    {
        return $project->runs()->create(['status' => 'completed', 'workflow_state' => [
            'execution_mode' => 'independent', 'action' => 'reviewing', 'paper_ids' => [],
            'reviewing' => ['title' => 'Test', 'subtitle' => 'Draf', 'sections' => [
                ['heading' => 'Cakupan tinjauan', 'paragraphs' => ['Apa dampaknya?']],
                ['heading' => DraftEvidence::NARRATIVE[0], 'paragraphs' => [$claim.' [B1]']],
                ['heading' => 'Kutipan PDF', 'paragraphs' => ['[B1] Artikel [1], halaman 5 — '.self::QUOTE], 'chunk_ids' => [123]],
            ]],
        ]])->refresh();
    }
}
