<?php

namespace Tests\Feature;

use App\Agents\AnalysisAgent;
use App\Models\AgentStep;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\AI\AgentContext;
use App\Services\AI\AnalysisPendingException;
use App\Services\AI\OllamaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\GatewayFixture;
use Tests\TestCase;

class ArticleAnalysisResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_analysis_saves_synthesis_and_supported_gap_candidates_across_batches(): void
    {
        [$context, $paper, $document] = $this->source(13);
        AgentStep::create(['run_id' => $context->run->id, 'agent_name' => 'analysis', 'step_name' => 'analysis:paper:'.$paper->id, 'status' => 'completed', 'output_payload' => ['source_access_level' => 'full_text', 'title' => 'Checkpoint sebelum sintesis artikel']]);
        $calls = 0;
        $this->fakeAnalysis(function (array $output) use (&$calls): array {
            $calls++;

            return $output;
        });

        $analysis = $this->finish($context)['analyses'][0];
        $saved = $context->project->analyses()->firstOrFail()->structured_analysis;
        $this->assertSame(3, $calls);
        $this->assertSame($analysis['article_synthesis'], $saved['article_synthesis']);
        $this->assertEquals($analysis['research_gaps'], $saved['research_gaps']);
        $this->assertSame('supported', $analysis['analysis_status']);
        $this->assertCount(2, $analysis['research_gaps']);
        $last = $document->chunks()->orderByDesc('chunk_index')->firstOrFail();
        $this->assertContains($last->id, array_column($analysis['evidence_references'], 'chunk_id'));
        foreach ($analysis['research_gaps'] as $gap) {
            $this->assertSame('needs_human_review', $gap['review_status']);
            $this->assertSame($paper->id, $gap['evidence_references'][0]['paper_id']);
            $this->assertSame($document->id, $gap['evidence_references'][0]['document_id']);
            $this->assertNotNull($gap['evidence_references'][0]['page_number']);
        }
        $this->assertEquals($analysis, app(AnalysisAgent::class)->execute($context)->output['analyses'][0]);
        $this->assertSame(3, $calls);
    }

    public function test_gap_references_cannot_use_another_paper_or_chunk_or_a_fabricated_quote(): void
    {
        [$context, $paper, $document] = $this->source(1);
        [$foreignContext, $foreignPaper, $foreignDocument] = $this->source(1);
        $foreignChunk = $foreignDocument->chunks()->firstOrFail();
        $this->fakeAnalysis(function (array $output) use ($paper, $foreignPaper, $foreignChunk): array {
            $gap = $output['research_gaps'][0];
            $wrongSource = $gap;
            $wrongSource['title'] = 'Kandidat dengan sumber di luar artikel';
            $wrongSource['evidence_references'] = [
                ['paper_id' => $foreignPaper->id, 'chunk_id' => $foreignChunk->id, 'quote' => $foreignChunk->content],
                ['paper_id' => $paper->id, 'chunk_id' => $foreignChunk->id, 'quote' => $foreignChunk->content],
            ];
            $fabricated = $gap;
            $fabricated['title'] = 'Kandidat dengan kutipan yang dikarang';
            $fabricated['evidence_references'][0]['quote'] = 'Kutipan ini tidak pernah tertulis dalam PDF sumber.';
            $output['research_gaps'] = [$gap, $wrongSource, $fabricated];

            return $output;
        });

        $analysis = $this->finish($context)['analyses'][0];
        $this->assertSame('needs_human_review', $analysis['research_gaps'][0]['review_status']);
        foreach (array_slice($analysis['research_gaps'], 1) as $gap) {
            $this->assertSame([], $gap['evidence_references']);
            $this->assertSame('insufficient_evidence', $gap['review_status']);
        }
        $this->assertSame('insufficient_evidence', $analysis['analysis_status']);
        $this->assertSame(3, $analysis['rejected_reference_count']);
        $this->assertSame([$document->chunks()->firstOrFail()->id], array_column($analysis['evidence_references'], 'chunk_id'));
        $this->assertDatabaseCount('paper_analyses', 1);
        $this->assertFalse($foreignContext->project->analyses()->exists());
    }

    public function test_cancellation_during_generation_does_not_publish_article_synthesis_or_gaps(): void
    {
        [$context] = $this->source(1);
        $this->fakeAnalysis(function (array $output) use ($context): array {
            $context->run->update(['status' => 'cancelled']);

            return $output;
        });

        $this->assertSame(['analyses' => []], app(AnalysisAgent::class)->execute($context)->output);
        $this->assertDatabaseCount('paper_analyses', 0);
        $this->assertDatabaseCount('agent_steps', 0);
    }

    public function test_new_generation_requires_the_article_synthesis_and_gap_fields(): void
    {
        [$context] = $this->source(1);
        $this->fakeAnalysis(function (array $output): array {
            unset($output['article_synthesis'], $output['research_gaps']);

            return $output;
        });

        try {
            app(AnalysisAgent::class)->execute($context);
            $this->fail('Keluaran baru wajib memuat sintesis dan kandidat celah artikel.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('paper_analyses', 0);
            $this->assertDatabaseCount('agent_steps', 0);
        }
    }

    private function source(int $count): array
    {
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $paper = Paper::create(['title' => 'Kajian pembelajaran AI']);
        $project->papers()->attach($paper->id);
        $run = $project->runs()->create(['status' => 'analyzing', 'current_stage' => 'analyzing', 'workflow_state' => ['execution_mode' => 'independent', 'action' => 'analyzing', 'paper_ids' => [$paper->id]]]);
        $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'kajian.pdf', 'storage_path' => 'testing/kajian-'.$project->id.'.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', (string) $project->id), 'extraction_status' => 'indexed']);
        for ($index = 0; $index < $count; $index++) {
            $document->chunks()->create(['chunk_index' => $index, 'page_number' => $index + 1, 'content' => 'Studi pada halaman '.($index + 1).' membatasi pengamatan selama satu semester.']);
        }

        return [new AgentContext($project, $run), $paper, $document];
    }

    private function fakeAnalysis(callable $transform): void
    {
        Http::fake([OllamaService::ENDPOINT => function (Request $request) use ($transform) {
            $input = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR)['data'];
            if ($input['mode'] === 'extract') {
                $chunk = end($input['chunks']);
                $references = [['paper_id' => $input['paper']['id'], 'chunk_id' => $chunk['id'], 'quote' => $chunk['content']]];
                $gaps = [['title' => 'Dampak lintas semester', 'description' => 'Artikel ini membatasi pengamatan selama satu semester.', 'proposed_question' => 'Bagaimana hasil berubah pada semester berikutnya?', 'suggested_methodology' => 'Studi longitudinal.', 'evidence_references' => $references]];
                $synthesis = 'Sintesis hasil dan keterbatasan dari bagian artikel yang diberikan.';
            } else {
                $references = array_values(array_unique(array_merge(...array_column($input['parts'], 'evidence_references')), SORT_REGULAR));
                $gaps = array_slice(array_merge(...array_column($input['parts'], 'research_gaps')), 0, 3);
                $synthesis = implode(' ', array_column($input['parts'], 'article_synthesis'));
                foreach ($gaps as &$gap) {
                    unset($gap['review_status']);
                    $gap['evidence_references'] = array_map(fn (array $reference): array => array_intersect_key($reference, array_flip(['paper_id', 'chunk_id', 'quote'])), $gap['evidence_references']);
                }
                unset($gap);
                $references = array_map(fn (array $reference): array => array_intersect_key($reference, array_flip(['paper_id', 'chunk_id', 'quote'])), $references);
            }
            $output = ['title' => $input['paper']['title'], 'research_objective' => null, 'methodology' => null, 'research_design' => null, 'sample' => null, 'variables' => null, 'main_findings' => 'Temuan dibatasi satu semester.', 'limitations' => 'Pengamatan singkat.', 'recommendations' => 'Penelitian lanjut.', 'article_synthesis' => $synthesis, 'research_gaps' => $gaps, 'evidence_references' => $references, 'source_access_level' => 'full_text', 'analysis_status' => 'supported'];

            return Http::response(GatewayFixture::chat(json_encode($transform($output), JSON_THROW_ON_ERROR)));
        }]);
    }

    private function finish(AgentContext $context): array
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            try {
                return app(AnalysisAgent::class)->execute($context)->output;
            } catch (AnalysisPendingException) {
                continue;
            }
        }
        $this->fail('Analisis artikel tidak selesai dalam batas fixture.');
    }
}
