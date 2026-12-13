<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\AI\OllamaService;
use App\Services\AI\ResponseEvaluation;
use App\Services\Documents\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ResponseEvaluationTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_job_path_is_measured_and_rolled_back_without_changing_existing_chat(): void
    {
        [$project, $source] = $this->source();
        $existing = ChatMessage::factory()->create(['project_id' => $project->id, 'content' => 'Percakapan pengguna tetap.']);
        $cases = $this->cases($source['paper_id']);
        $retrieval = $this->mock(RetrievalService::class);
        $retrieval->shouldReceive('retrieve')->once()->withArgs(fn ($actual, $question) => $actual->id === $project->id && $question === 'Pertanyaan terjawab.')->andReturn([$source]);
        $retrieval->shouldReceive('retrieve')->once()->withArgs(fn ($actual, $question) => $question === 'Pertanyaan tanpa bukti.')->andReturn([]);
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->once()->andReturn([
            'answer' => 'Jawaban dengan sumber yang benar.', 'evidence_status' => 'supported', 'citations' => [['chunk_id' => $source['chunk_id']]],
        ]);
        $service = app(ResponseEvaluation::class);
        $report = $service->run($project, $service->cases($project, ['version' => 1, 'cases' => $cases]), 1);

        $this->assertSame(2, $report['sample_count']);
        $this->assertSame(0, $report['diagnostics']['repeated_cases']);
        $this->assertEquals(1.0, $report['quantitative']['completion_rate']['value']);
        $this->assertEquals(1.0, $report['quantitative']['citation_validity']['value']);
        $this->assertEquals(1.0, $report['quantitative']['cited_paper_recall']['value']);
        $this->assertEquals(1.0, $report['quantitative']['abstention_accuracy']['value']);
        $this->assertSame('not_evaluated', $report['overall_status']);
        $this->assertSame('not_evaluated', $report['qualitative']['status']);
        $this->assertNull($report['qualitative']['dimensions']['correctness']['mean']);
        $this->assertDatabaseCount('research_messages', 1);
        $this->assertDatabaseCount('chat_sessions', 1);
        $this->assertDatabaseCount('tool_execution_logs', 0);
        $this->assertSame('Percakapan pengguna tetap.', $existing->fresh()->content);
        $this->assertSame('Jawaban dengan sumber yang benar.', $report['samples'][0]['answer']);
        $this->assertSame($source['content'], $report['samples'][0]['sources'][0]['quote']);
        $this->assertCount(2, $report['samples'][0]['tools']);
        $this->assertCount(1, $report['samples'][1]['tools']);
    }

    public function test_repeated_wrong_answers_can_be_consistent_without_passing(): void
    {
        [$project, $source] = $this->source();
        $this->mock(RetrievalService::class)->shouldReceive('retrieve')->times(6)->andReturn([], [], [], [$source], [], []);
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->once()->andReturn([
            'answer' => 'Sumber terdeteksi.', 'evidence_status' => 'supported', 'citations' => [['chunk_id' => $source['chunk_id']]],
        ]);
        $cases = $this->cases($source['paper_id']);
        $report = app(ResponseEvaluation::class)->run($project, $cases, 3);
        $this->assertSame(2, $report['diagnostics']['repeated_cases']);
        $this->assertSame(1, $report['diagnostics']['stable_status_and_papers']);
        $this->assertSame([$cases[1]['id']], $report['diagnostics']['unstable_case_ids']);
        $this->assertSame(0, $report['diagnostics']['by_category'][$cases[0]['category']]['correct_status']);
        $this->assertSame('failed', $report['overall_status']);
    }

    public function test_failures_stay_in_denominators_and_no_citations_are_not_a_perfect_score(): void
    {
        [$project, $source] = $this->source();
        $this->mock(RetrievalService::class)->shouldReceive('retrieve')->twice()->andThrow(new RuntimeException('Simulated provider failure.'));
        $this->mock(OllamaService::class)->shouldNotReceive('structuredChat');
        $report = app(ResponseEvaluation::class)->run($project, $this->cases($source['paper_id']), 1);

        $this->assertSame('failed', $report['overall_status']);
        $this->assertEquals(0.0, $report['quantitative']['completion_rate']['value']);
        $this->assertSame(2, $report['quantitative']['completion_rate']['denominator']);
        $this->assertNull($report['quantitative']['citation_validity']['value']);
        $this->assertSame('not_evaluated', $report['quantitative']['citation_validity']['status']);
        $this->assertEquals(0.0, $report['quantitative']['cited_paper_recall']['value']);
        $this->assertSame('failed', $report['quantitative']['tool_success_rate']['status']);
        $this->assertCount(2, $report['samples']);
        $this->assertSame(RuntimeException::class, $report['samples'][0]['failure_class']);
        $this->assertSame(2, $report['quantitative']['latency_ms']['count']);
        $this->assertDatabaseCount('research_messages', 0);
        $this->assertDatabaseCount('chat_sessions', 0);
        $this->assertDatabaseCount('tool_execution_logs', 0);
    }

    public function test_human_reviews_are_bound_to_snapshot_and_require_two_reviewers_for_every_sample(): void
    {
        [$project, $source] = $this->source();
        $this->mock(RetrievalService::class)->shouldReceive('retrieve')->twice()->andReturn([$source], []);
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->once()->andReturn([
            'answer' => 'Jawaban.', 'evidence_status' => 'supported', 'citations' => [['chunk_id' => $source['chunk_id']]],
        ]);
        $service = app(ResponseEvaluation::class);
        $report = $service->run($project, $this->cases($source['paper_id']), 1);
        $reviews = [];
        foreach ($report['samples'] as $sample) {
            foreach (['Reviewer A', 'Reviewer B'] as $reviewer) {
                $reviews[] = ['sample_id' => $sample['sample_id'], 'response_sha256' => $sample['response_sha256'],
                    'reviewer' => $reviewer, 'scores' => array_fill_keys(ResponseEvaluation::DIMENSIONS, 4), 'notes' => 'Diperiksa terhadap PDF dan jawaban acuan.'];
            }
        }
        $this->assertSame('passed', $service->assess($report, $reviews)['overall_status']);
        $this->assertSame('not_evaluated', $service->assess($report, array_slice($reviews, 0, 3))['overall_status']);
        $low = $reviews;
        $low[0]['scores']['grounding'] = 2;
        $this->assertSame('failed', $service->assess($report, $low)['overall_status']);
        $tampered = $report;
        $tampered['samples'][0]['duration_ms']++;
        try {
            $service->assess($tampered, $reviews);
            $this->fail('Perubahan metrik pada snapshot harus memutus hash review.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        try {
            $service->assess($report, [...$reviews, array_merge($reviews[0], ['reviewer' => ' reviewer a '])]);
            $this->fail('Reviewer yang sama tidak boleh dihitung dua kali.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $reviews[0]['response_sha256'] = str_repeat('0', 64);
        $this->expectException(ValidationException::class);
        $service->assess($report, $reviews);
    }

    public function test_foreign_gold_sources_are_rejected_before_inference(): void
    {
        [$project] = $this->source();
        [, $foreignSource] = $this->source();
        $this->mock(RetrievalService::class)->shouldNotReceive('retrieve');
        $this->expectException(ValidationException::class);
        app(ResponseEvaluation::class)->cases($project, ['version' => 1, 'cases' => $this->cases($foreignSource['paper_id'])]);
    }

    public function test_same_gold_paper_can_be_used_in_different_cases(): void
    {
        [$project, $source] = $this->source();
        $cases = $this->cases($source['paper_id']);
        $cases[] = array_merge($cases[0], ['id' => 'supported-second', 'question' => 'Pertanyaan kedua.']);
        $this->assertCount(3, app(ResponseEvaluation::class)->cases($project, ['version' => 1, 'cases' => $cases]));
    }

    public function test_command_enforces_owner_private_output_and_keeps_review_mode_offline(): void
    {
        [$project, $source] = $this->source();
        $filename = 'test-'.bin2hex(random_bytes(5)).'.json';
        $path = storage_path('app/private/evaluations/'.$filename);
        $reviewFilename = 'review-'.$filename;
        $reviewPath = storage_path('app/private/evaluations/'.$reviewFilename);
        $input = tempnam(sys_get_temp_dir(), 'eval-cases-');
        file_put_contents($input, json_encode(['version' => 1, 'cases' => $this->cases($source['paper_id'])]));
        $this->mock(RetrievalService::class)->shouldReceive('retrieve')->twice()->andReturn([$source], []);
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->once()->andReturn([
            'answer' => 'Jawaban.', 'evidence_status' => 'supported', 'citations' => [['chunk_id' => $source['chunk_id']]],
        ]);
        try {
            $this->artisan('ai:evaluate', ['--project' => $project->id, '--user' => $project->user_id + 10000, '--cases' => $input, '--output' => $filename])->assertExitCode(1);
            $this->artisan('ai:evaluate', ['--project' => $project->id, '--user' => $project->user_id, '--cases' => $input, '--output' => '../escape.json'])->assertExitCode(1);
            $this->artisan('ai:evaluate', ['--project' => $project->id, '--user' => $project->user_id, '--cases' => $input, '--output' => $filename])->assertExitCode(2);
            $this->assertFileExists($path);
            $report = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('chat_rag', $report['scope']);
            $this->artisan('ai:evaluate', ['--report' => $path, '--user' => $project->user_id, '--output' => $filename])->assertExitCode(1);
            $this->assertSame($report, json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
            $this->artisan('ai:evaluate', ['--report' => $path, '--user' => $project->user_id, '--output' => $reviewFilename])->assertExitCode(2);
            $this->assertSame($report['samples'], json_decode(file_get_contents($reviewPath), true, 512, JSON_THROW_ON_ERROR)['samples']);
            $this->assertDatabaseCount('research_messages', 0);
        } finally {
            @unlink($path);
            @unlink($reviewPath);
            @unlink($input);
        }
    }

    /** @return array{ResearchProject, array<string, mixed>} */
    private function source(): array
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::query()->create(['title' => 'Artikel sumber pengujian evaluasi', 'authors' => ['Penulis Uji'], 'publication_year' => 2026]);
        $project->papers()->attach($paper->id);
        $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'source.pdf', 'storage_path' => 'private/source.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', (string) $project->id), 'extraction_status' => 'indexed']);
        $chunk = $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => 'Cuplikan sumber asli cukup panjang untuk diuji.']);

        return [$project, ['chunk_id' => $chunk->id, 'document_id' => $document->id, 'paper_id' => $paper->id, 'page_number' => 1, 'content' => $chunk->content]];
    }

    /** @return list<array<string, mixed>> */
    private function cases(int $paperId): array
    {
        return [
            ['id' => 'supported', 'category' => 'factual', 'question' => 'Pertanyaan terjawab.', 'reference_answer' => 'Jawaban acuan yang diperiksa manusia.', 'expected_evidence_status' => 'supported', 'expected_paper_ids' => [$paperId]],
            ['id' => 'abstain', 'category' => 'abstention', 'question' => 'Pertanyaan tanpa bukti.', 'reference_answer' => 'Nyatakan bukti tidak memadai.', 'expected_evidence_status' => 'insufficient_evidence', 'expected_paper_ids' => []],
        ];
    }
}
