<?php

namespace Tests\Feature;

use App\Agents\AnalysisAgent;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\AI\AgentContext;
use App\Services\AI\ToolRegistry;
use App\Services\AI\WorkflowStateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FullTextAnalysisToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_tool_rejects_abstract_only_output_and_indexed_documents_without_actual_text(): void
    {
        [$project, $paper, $context] = $this->source();
        $tool = app(ToolRegistry::class);
        $analysis = ['source_access_level' => 'abstract_only', 'evidence_references' => []];
        try {
            $tool->execute(app(AnalysisAgent::class), 'save_paper_analysis', ['paper_id' => $paper->id, 'analysis' => $analysis], $context);
            $this->fail('Keluaran abstrak harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('analysis.source_access_level', $exception->errors());
        }

        $analysis['source_access_level'] = 'full_text';
        try {
            $tool->execute(app(AnalysisAgent::class), 'save_paper_analysis', ['paper_id' => $paper->id, 'analysis' => $analysis], $context);
            $this->fail('Label indexed tanpa isi dokumen harus ditolak.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('isi artikel lengkap', $exception->getMessage());
        }
        $this->assertDatabaseCount('paper_analyses', 0);
    }

    public function test_tool_uses_independent_article_scope_and_accepts_only_indexed_document_quotes(): void
    {
        [$project, $paper, $context] = $this->source();
        $document = $project->documents()->firstOrFail();
        $chunk = $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => 'Bukti dari isi dokumen penelitian lengkap.']);
        $foreign = Paper::query()->create(['title' => 'Artikel di luar permintaan']);
        $project->papers()->attach($foreign->id, ['is_selected' => true]);
        $bad = [
            ['paper_id' => $paper->id, 'chunk_id' => null, 'quote' => $paper->abstract],
            ['paper_id' => $foreign->id, 'chunk_id' => $chunk->id, 'quote' => $chunk->content],
        ];
        $good = ['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => $chunk->content];

        $result = app(ToolRegistry::class)->execute(app(AnalysisAgent::class), 'save_paper_analysis', ['paper_id' => $paper->id, 'analysis' => ['source_access_level' => 'full_text', 'evidence_references' => [$good, ...$bad]]], $context);

        $this->assertSame('insufficient_evidence', $result['evidence_status']);
        $saved = $project->analyses()->firstOrFail();
        $this->assertSame('full_text', $saved->evidence_level);
        $this->assertCount(1, $saved->structured_analysis['evidence_references']);
        $this->assertSame($chunk->id, $saved->structured_analysis['evidence_references'][0]['chunk_id']);
        $this->assertCount(2, $saved->structured_analysis['invalid_references']);
        $this->assertFalse((bool) $project->papers()->whereKey($paper->id)->firstOrFail()->pivot->is_selected);
    }

    public function test_legacy_workflow_cannot_start_while_a_pdf_is_downloading(): void
    {
        [$project] = $this->source();
        $project->runs()->delete();
        $project->documents()->update(['extraction_status' => 'downloading']);

        $this->expectException(ValidationException::class);
        app(WorkflowStateManager::class)->start($project);
    }

    /** @return array{ResearchProject, Paper, AgentContext} */
    private function source(): array
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::query()->create(['title' => 'Artikel teks lengkap', 'abstract' => 'Abstrak berbeda yang tidak boleh dianggap bukti PDF.']);
        $project->papers()->attach($paper->id, ['is_selected' => false]);
        $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'artikel.pdf', 'storage_path' => 'testing/article.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', 'article'), 'extraction_status' => 'indexed']);
        $run = $project->runs()->create(['status' => 'analyzing', 'workflow_state' => ['execution_mode' => 'independent', 'paper_ids' => [$paper->id]]]);

        return [$project, $paper, new AgentContext($project, $run)];
    }
}
