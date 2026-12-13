<?php

namespace Tests\Feature;

use App\Agents\VerificationAgent;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\AI\AgentContext;
use App\Services\AI\AgentOrchestrator;
use App\Services\AI\OllamaService;
use App\Services\AI\WorkflowStateManager;
use App\Services\Reports\ResearchReportContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class IndependentAiSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_independent_verification_reads_and_updates_only_the_requested_project_claim_run(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $other = ResearchProject::factory()->create();
        $source = $project->runs()->create(['status' => 'completed']);
        $independent = $project->runs()->create(['status' => 'verifying', 'workflow_state' => ['execution_mode' => 'independent']]);
        $paper = Paper::query()->create(['title' => 'Sumber klaim', 'abstract' => 'Kutipan sumber yang dapat diperiksa.']);
        $project->papers()->attach($paper->id, ['is_selected' => false]);
        $outsideAction = Paper::query()->create(['title' => 'Artikel lain dipilih pada alur lama']);
        $project->papers()->attach($outsideAction->id, ['is_selected' => true]);
        $independent->update(['workflow_state' => ['execution_mode' => 'independent', 'paper_ids' => [$paper->id]]]);
        $target = $source->claims()->create(['project_id' => $project->id, 'claim_text' => 'Klaim yang dipilih', 'verification_status' => 'needs_human_review']);
        $target->evidence()->create(['paper_id' => $paper->id, 'evidence_text' => 'Kutipan sumber yang dapat diperiksa.', 'support_type' => 'abstract']);
        $current = $independent->claims()->create(['project_id' => $project->id, 'claim_text' => 'Klaim run lain', 'verification_status' => 'needs_human_review']);
        $foreign = $source->claims()->create(['project_id' => $other->id, 'claim_text' => 'Klaim proyek asing', 'verification_status' => 'needs_human_review']);
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->once()->withArgs(function (array $messages, array $schema) use ($target): bool {
            $input = json_decode($messages[1]['content'], true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame([$target->id], array_column($input['data']['claims'], 'id'));

            return true;
        })->andReturn(['checks' => [['claim_id' => $target->id, 'status' => 'verified', 'feedback' => 'Sesuai sumber.']], 'revision_requested' => false, 'feedback' => 'Selesai.']);
        $context = new AgentContext($project, $independent, ['claim_run_id' => $source->id]);

        $result = app(VerificationAgent::class)->execute($context)->output;
        $this->assertSame([['claim_id' => $target->id, 'status' => 'verified', 'feedback' => 'Sesuai sumber.']], $result['checks']);
        $this->assertSame([$paper->id], array_column($result['metadata_checks'], 'paper_id'));
        $result['checks'][] = ['claim_id' => $current->id, 'status' => 'verified'];
        $result['checks'][] = ['claim_id' => $foreign->id, 'status' => 'verified'];
        (new \ReflectionMethod(AgentOrchestrator::class, 'persist'))->invoke(app(AgentOrchestrator::class), 'verifying', $result, $context);

        $this->assertSame('verified', $target->fresh()->verification_status);
        $this->assertSame('needs_human_review', $current->fresh()->verification_status);
        $this->assertSame('needs_human_review', $foreign->fresh()->verification_status);
    }

    public function test_independent_verification_rejects_a_source_run_from_another_project(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $project->runs()->create(['status' => 'verifying']);
        $foreignRun = ResearchProject::factory()->create()->runs()->create(['status' => 'completed']);
        $this->mock(OllamaService::class)->shouldNotReceive('structuredChat');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Run sumber klaim tidak tersedia dalam proyek ini.');
        app(VerificationAgent::class)->execute(new AgentContext($project, $run, ['claim_run_id' => $foreignRun->id]));
    }

    public function test_pdf_evidence_with_a_deleted_chunk_cannot_be_reinterpreted_as_matching_abstract_evidence(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $run = $project->runs()->create(['status' => 'verifying']);
        $paper = Paper::query()->create(['title' => 'Sumber yang berubah', 'abstract' => 'Kutipan sama juga tercantum dalam abstrak.']);
        $project->papers()->attach($paper->id, ['is_selected' => true]);
        $claim = $run->claims()->create(['project_id' => $project->id, 'claim_text' => 'Klaim dari PDF lama']);
        $claim->evidence()->create(['paper_id' => $paper->id, 'chunk_id' => null, 'evidence_text' => 'Kutipan sama juga tercantum dalam abstrak.', 'support_type' => 'document']);
        $this->mock(OllamaService::class)->shouldReceive('structuredChat')->once()->andReturn(['checks' => [['claim_id' => $claim->id, 'status' => 'verified', 'feedback' => 'Model menyatakan cocok.']], 'revision_requested' => false, 'feedback' => 'Selesai.']);

        $result = app(VerificationAgent::class)->execute(new AgentContext($project, $run))->output;

        $this->assertSame('unsupported', $result['checks'][0]['status']);
        $this->assertTrue($result['revision_requested']);
    }

    public function test_completed_independent_results_remain_drafts_without_an_actual_owner_approval(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $project->runs()->create(['status' => 'completed', 'workflow_state' => ['execution_mode' => 'independent']]);
        $reports = app(ResearchReportContent::class);

        $this->assertStringContainsString('Status laporan: Draf;', $reports->markdown($reports->build($project, $run)));
        $run->update(['workflow_state' => ['approved_by' => $project->user_id]]);
        $this->assertStringContainsString('Status laporan: Draf;', $reports->markdown($reports->build($project, $run)));
        $run->update(['workflow_state' => ['approved_by' => $project->user_id + 1, 'approved_at' => now()->toIso8601String()]]);
        $this->assertStringContainsString('Status laporan: Draf;', $reports->markdown($reports->build($project, $run)));
        $run->update(['workflow_state' => ['approved_by' => $project->user_id, 'approved_at' => now()->toIso8601String()]]);
        $this->assertStringContainsString('Disetujui oleh pengguna.', $reports->markdown($reports->build($project, $run)));
    }

    public function test_legacy_workflow_actions_cannot_chain_or_approve_independent_runs(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::query()->create(['title' => 'Artikel mandiri']);
        $project->papers()->attach($paper->id, ['is_selected' => false]);
        $run = $project->runs()->create(['status' => 'failed', 'current_stage' => 'analyzing', 'workflow_state' => ['execution_mode' => 'independent']]);
        $workflow = app(WorkflowStateManager::class);
        foreach (['resume' => 'failed', 'select' => 'awaiting_paper_selection', 'approve' => 'awaiting_approval'] as $action => $status) {
            $run->update(['status' => $status]);
            try {
                $action === 'select' ? $workflow->select($project, [$paper->id]) : $workflow->{$action}($project);
                $this->fail('Aksi workflow lama harus menolak run mandiri.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('workflow', $exception->errors());
            }
            $this->assertSame($status, $run->fresh()->status);
            $this->assertArrayNotHasKey('approved_at', $run->workflow_state);
            $this->assertFalse((bool) $project->papers()->firstOrFail()->pivot->is_selected);
        }
    }
}
