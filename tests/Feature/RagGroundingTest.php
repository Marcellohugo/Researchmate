<?php

namespace Tests\Feature;

use App\Jobs\AnswerResearchQuestion;
use App\Models\ChatMessage;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\AI\OllamaService;
use App\Services\AI\ResponseEvaluation;
use App\Services\Documents\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\GatewayFixture;
use Tests\Support\QdrantFixture;
use Tests\TestCase;

class RagGroundingTest extends TestCase
{
    use RefreshDatabase;

    public function test_scoped_sample_question_prioritises_the_actual_count_within_the_same_budget(): void
    {
        Http::preventStrayRequests();
        QdrantFixture::fake();
        Http::fake([OllamaService::EMBEDDINGS_ENDPOINT => Http::response(GatewayFixture::embeddings([[1, 0, 0]]))]);
        config(['ai.retrieval_limit' => 1]);
        $project = ResearchProject::factory()->create();
        $title = 'Pengukuran kemampuan belajar mandiri mahasiswa';
        $this->source($project, $title, 3);
        $project->documents()->first()->chunks()->where('chunk_index', 2)->update(['content' => 'Our final sample included 87 participants.']);
        $evidence = app(RetrievalService::class)->retrieve($project, "Dalam artikel $title berapa ukuran sampel?");
        $this->assertCount(1, $evidence);
        $this->assertSame(3, $evidence[0]['page_number']);
        Http::assertSentCount(2);
    }

    public function test_comparison_balances_a_full_title_and_a_main_title_with_one_embedding(): void
    {
        Http::preventStrayRequests();
        QdrantFixture::fake();
        Http::fake([OllamaService::EMBEDDINGS_ENDPOINT => Http::response(GatewayFixture::embeddings([[1, 0, 0]]))]);
        config(['ai.retrieval_limit' => 2]);
        $project = ResearchProject::factory()->create();
        $title = 'Penilaian hasil belajar mahasiswa pendidikan dasar';
        $prefix = 'Pengukuran kemampuan belajar mandiri mahasiswa';
        $this->source(ResearchProject::factory()->create(), $title);
        $this->source($project, 'Artikel lain di dalam proyek ini');
        $first = $this->source($project, $title, 3);
        $second = $this->source($project, $prefix.': studi kualitatif');

        $evidence = app(RetrievalService::class)->retrieve($project, "Bandingkan $title dan $prefix.");

        $this->assertEqualsCanonicalizing([$first['paper_id'], $second['paper_id']], array_column($evidence, 'paper_id'));
        Http::assertSentCount(3); // Satu embedding dan dua pencarian yang hanya menyasar artikel terkait.
    }

    public function test_evaluation_separates_retrieval_from_unique_citations_and_drops_unrelated_sources_on_abstention(): void
    {
        $project = ResearchProject::factory()->create();
        $first = $this->source($project, 'Studi kelas pertama');
        $second = $this->source($project, 'Studi kelas kedua');
        $cases = [
            ['id' => 'compare', 'category' => 'comparison', 'question' => 'Bandingkan kedua kelas.', 'reference_answer' => 'Kedua penelitian menggunakan wawancara.',
                'expected_evidence_status' => 'supported', 'expected_paper_ids' => [$first['paper_id'], $second['paper_id']]],
            ['id' => 'missing', 'category' => 'abstention', 'question' => 'Berapa biaya kuliahnya?', 'reference_answer' => 'Tidak cukup bukti.',
                'expected_evidence_status' => 'insufficient_evidence', 'expected_paper_ids' => []],
        ];
        $citation = ['chunk_id' => $first['chunk_id']];
        $this->mock(RetrievalService::class)->shouldReceive('retrieve')->twice()->andReturn([$first, $second]);
        $incomplete = ['answer' => 'Kelas pertama menggunakan wawancara.', 'evidence_status' => 'supported', 'citations' => [$citation, $citation]];
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->times(3)->andReturn(
            $incomplete, $incomplete,
            ['answer' => 'Bukti biaya kuliah belum cukup.', 'evidence_status' => 'insufficient_evidence', 'citations' => [$citation]],
        );
        $report = app(ResponseEvaluation::class)->run($project, $cases, 1);

        $this->assertEquals(1.0, $report['quantitative']['retrieved_paper_recall']['value']);
        $this->assertEquals(0.0, $report['quantitative']['cited_paper_recall']['value']);
        $this->assertEquals(1.0, $report['quantitative']['abstention_accuracy']['value']);
        $this->assertSame(0, $report['samples'][0]['citation_count']);
        $this->assertSame('insufficient_evidence', $report['samples'][0]['evidence_status']);
        $this->assertSame([], $report['samples'][1]['sources']);
        $this->assertSame('failed', $report['overall_status']);
    }

    public function test_answers_with_unsubstantiated_figures_get_only_one_chance_to_correct_them(): void
    {
        $project = ResearchProject::factory()->create();
        $source = $this->source($project, 'Penelitian instrumen survei');
        $source['content'] = 'A five-point Likert scale with 12 items.';
        $project->documents()->firstOrFail()->chunks()->update(['content' => $source['content']]);
        $bad = ['answer' => 'Skala menggunakan tujuh poin.', 'evidence_status' => 'supported', 'citations' => [['chunk_id' => $source['chunk_id']]]];
        $valid = array_replace($bad, ['answer' => 'Skala lima poin dengan 12 butir.']);
        $this->mock(RetrievalService::class)->shouldReceive('retrieve')->twice()->andReturn([$source]);
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->times(4)->andReturn($bad, $valid, $bad, $bad);
        $messages = ChatMessage::factory()->count(2)->create(['project_id' => $project->id, 'status' => 'pending']);
        foreach ($messages as $message) {
            (new AnswerResearchQuestion($message->id, 'Berapa poin?'))->handle(app(RetrievalService::class), app(OllamaService::class));
            $message->refresh();
        }
        $this->assertSame($valid['answer'], $messages[0]->content);
        $this->assertSame('supported', $messages[0]->evidence_status);
        $this->assertSame('insufficient_evidence', $messages[1]->evidence_status);
        $this->assertSame([], $messages[1]->source_references);
        $this->assertStringNotContainsString('tujuh', $messages[1]->content);
    }

    public function test_answer_job_cannot_overwrite_a_user_question_or_mark_a_completed_answer_failed(): void
    {
        $question = ChatMessage::factory()->create(['role' => 'user', 'status' => 'pending']);
        $answer = ChatMessage::factory()->create(['status' => 'completed']);
        $retrieval = $this->mock(RetrievalService::class);
        $retrieval->shouldNotReceive('retrieve');
        $job = new AnswerResearchQuestion($question->id, 'Pertanyaan lain');
        $job->handle($retrieval, app(OllamaService::class));
        $job->failed(null);
        (new AnswerResearchQuestion($answer->id, 'Pertanyaan lain'))->failed(null);

        $this->assertSame('pending', $question->fresh()->status);
        $this->assertSame('completed', $answer->fresh()->status);
    }

    /** @return array<string, mixed> */
    private function source(ResearchProject $project, string $title, int $size = 1): array
    {
        $paper = Paper::query()->create(['title' => $title, 'authors' => ['Penulis Uji']]);
        $project->papers()->attach($paper);
        $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'source.pdf',
            'storage_path' => 'private/'.$paper->id.'.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100,
            'file_hash' => hash('sha256', (string) $paper->id), 'extraction_status' => 'indexed']);
        for ($i = 0; $i < $size; $i++) {
            $document->chunks()->create(['chunk_index' => $i, 'page_number' => $i + 1, 'content' => 'Penelitian menggunakan wawancara.',
                'embedding' => '[1,0,0]', 'embedding_dimensions' => 3, 'embedding_model' => config('ai.embed_model')]);
        }
        $chunk = $document->chunks()->firstOrFail();

        return ['chunk_id' => $chunk->id, 'document_id' => $document->id, 'paper_id' => $paper->id, 'page_number' => 1, 'content' => $chunk->content];
    }
}
